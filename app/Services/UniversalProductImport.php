<?php

namespace App\Services;

use App\Models\HsnGstRate;
use App\Models\MedicineCategory;
use App\Models\UniversalProduct;
use App\Support\Gst;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CSV import for the master catalogue (universal_products).
 *
 * preview() checks every row without saving; import() saves only the rows marked "new".
 * Duplicates (same name + manufacturer, ignoring case, spaces and punctuation) are skipped,
 * both against the catalogue and within the file.
 */
class UniversalProductImport
{
    public const COLUMNS = ['name', 'salt_composition', 'manufacturer', 'category', 'hsn_code', 'gst_rate', 'drug_schedule', 'description'];

    private const SCHEDULES = ['OTC', 'H', 'H1', 'X', 'G'];

    /** Header spellings people actually use (distributor exports, Excel sheets). */
    private const ALIASES = [
        'name' => ['name', 'product', 'product name', 'productname', 'medicine', 'medicine name', 'item', 'item name', 'brand'],
        'salt_composition' => ['salt', 'salt composition', 'salt_composition', 'composition', 'generic', 'generic name', 'molecule'],
        'manufacturer' => ['manufacturer', 'mfr', 'mfg', 'company', 'manufacturer name', 'make'],
        'category' => ['category', 'form', 'dosage form', 'type', 'medicine category'],
        'hsn_code' => ['hsn', 'hsn code', 'hsn_code', 'hsn/sac'],
        'gst_rate' => ['gst', 'gst rate', 'gst_rate', 'gst %', 'gst%', 'tax', 'tax %', 'igst', 'igst %'],
        'drug_schedule' => ['schedule', 'drug schedule', 'drug_schedule', 'sch'],
        'description' => ['description', 'desc', 'notes', 'indication', 'indications', 'uses'],
    ];

    /** CSV template with the expected header and two example rows. */
    public static function template(): string
    {
        $rows = [
            self::COLUMNS,
            ['Dolo 650', 'Paracetamol 650mg', 'Micro Labs', 'Tablet', '30049099', '5', 'OTC', 'Fever and pain'],
            ['Augmentin 625 Duo', 'Amoxicillin 500mg + Clavulanic Acid 125mg', 'GSK', 'Tablet', '30042019', '', 'H', 'GST left blank: filled from the HSN rule'],
        ];
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens it as UTF-8
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /**
     * Check every row. Nothing is saved.
     * The file is read row by row, so large files don't fill memory; only a sample of rows
     * (errors first) is returned for display, with exact counts for all of them.
     *
     * @return array{rows: array, summary: array, truncated: bool}
     */
    public function preview(UploadedFile $file): array
    {
        $this->prepareForLargeFile();
        $ctx = $this->context();
        $limits = config('imports.universal_products.preview_samples');

        $summary = ['total' => 0, 'new' => 0, 'duplicate' => 0, 'error' => 0];
        $samples = ['error' => [], 'new' => [], 'duplicate' => []];

        $this->eachRow($file, function (int $line, array $values) use (&$ctx, &$summary, &$samples, $limits) {
            $row = $this->checkRow($line, $values, $ctx['categories'], $ctx['rules'], $ctx['existing'], $ctx['seen']);
            $summary['total']++;
            $summary[$row['status']]++;
            if (count($samples[$row['status']]) < $limits[$row['status']]) {
                $samples[$row['status']][] = $row;
            }
        });

        $rows = array_merge($samples['error'], $samples['new'], $samples['duplicate']);
        usort($rows, fn ($a, $b) => $a['line'] <=> $b['line']);

        return [
            'rows' => $rows,
            'summary' => $summary,
            'truncated' => count($rows) < $summary['total'],
        ];
    }

    /**
     * Save the rows that preview() marks "new", in batches.
     *
     * @return array{created: int, duplicate: int, error: int}
     */
    public function import(UploadedFile $file, bool $verified): array
    {
        $this->prepareForLargeFile();
        $ctx = $this->context();
        $slugs = UniversalProduct::query()->whereNotNull('slug')->pluck('slug')->flip()->all();
        $chunkSize = config('imports.universal_products.chunk');

        $counts = ['created' => 0, 'duplicate' => 0, 'error' => 0];
        $buffer = [];
        $now = now();

        DB::transaction(function () use ($file, $verified, &$ctx, &$slugs, &$counts, &$buffer, $chunkSize, $now) {
            $flush = function () use (&$buffer) {
                if ($buffer) {
                    UniversalProduct::insert($buffer);
                    $buffer = [];
                }
            };

            $this->eachRow($file, function (int $line, array $values) use (&$ctx, &$slugs, &$counts, &$buffer, $flush, $chunkSize, $verified, $now) {
                $row = $this->checkRow($line, $values, $ctx['categories'], $ctx['rules'], $ctx['existing'], $ctx['seen']);
                if ($row['status'] !== 'new') {
                    $counts[$row['status']]++;

                    return;
                }

                $d = $row['data'];
                $buffer[] = [
                    'name' => $d['name'],
                    'slug' => $this->claimSlug($d['name'], $d['manufacturer'], $slugs),
                    'salt_composition' => $d['salt_composition'],
                    'manufacturer' => $d['manufacturer'],
                    'medicine_category_id' => $d['medicine_category_id'],
                    'hsn_code' => $d['hsn_code'],
                    'gst_rate' => $d['gst_rate'],
                    'drug_schedule' => $d['drug_schedule'],
                    'description' => $d['description'],
                    'verified' => $verified,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $counts['created']++;

                if (count($buffer) >= $chunkSize) {
                    $flush();
                }
            });

            $flush();
        });

        return $counts;
    }

    /** Lookups shared by every row: categories, HSN rules, and products already in the catalogue. */
    private function context(): array
    {
        return [
            'categories' => MedicineCategory::all(['id', 'name']),
            'rules' => HsnGstRate::all(),
            'existing' => UniversalProduct::query()->toBase()->select(['name', 'manufacturer'])->cursor()
                ->mapWithKeys(fn ($p) => [self::key($p->name, $p->manufacturer) => true])
                ->all(),
            'seen' => [],
        ];
    }

    private function prepareForLargeFile(): void
    {
        @set_time_limit(0);
        if ($this->memoryLimitBytes() < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }
    }

    private function memoryLimitBytes(): int
    {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '-1') {
            return PHP_INT_MAX;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** Unique slug without a query per row: $taken holds every slug in use (as keys). */
    private function claimSlug(string $name, ?string $manufacturer, array &$taken): string
    {
        $base = Str::slug(trim($name.' '.$manufacturer)) ?: 'product';
        $slug = $base;
        $n = 2;
        while (isset($taken[$slug])) {
            $slug = $base.'-'.$n++;
        }
        $taken[$slug] = true;

        return $slug;
    }

    /** Same product = same name + manufacturer, ignoring case, spaces and punctuation ("DOLO-650" = "Dolo 650"). */
    public static function key(?string $name, ?string $manufacturer): string
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $s)));

        return $norm($name).'|'.$norm($manufacturer);
    }

    /**
     * Call $onRow(line, [column => value]) for every non-blank row, reading the file as a stream.
     */
    private function eachRow(UploadedFile $file, callable $onRow): void
    {
        $handle = fopen($file->getRealPath(), 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => 'Could not read the file.']);
        }

        try {
            $header = fgetcsv($handle);
            if (! $header) {
                throw ValidationException::withMessages(['file' => 'The file is empty.']);
            }
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]); // Excel BOM

            $map = $this->mapHeader($header);
            if (! in_array('name', $map, true)) {
                throw ValidationException::withMessages(['file' => 'No "name" column found. Download the template to see the expected columns.']);
            }

            $maxRows = config('imports.universal_products.max_rows');
            $count = 0;
            $line = 1;
            while (($values = fgetcsv($handle)) !== false) {
                $line++;
                if (count(array_filter($values, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue; // blank line
                }
                if (++$count > $maxRows) {
                    throw ValidationException::withMessages(['file' => 'Too many rows: the limit is '.number_format($maxRows).'. Split the file into smaller parts.']);
                }
                $row = [];
                foreach ($map as $i => $column) {
                    $row[$column] = $this->clean($values[$i] ?? '');
                }
                $onRow($line, $row);
            }

            if ($count === 0) {
                throw ValidationException::withMessages(['file' => 'The file has a header but no rows.']);
            }
        } finally {
            fclose($handle);
        }
    }

    /** @return array<int, string> column index => our column name (unknown columns are ignored) */
    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $title) {
            $t = Str::lower(trim(preg_replace('/\s+/', ' ', str_replace(['_', '.'], ' ', (string) $title))));
            foreach (self::ALIASES as $column => $names) {
                $names = array_map(fn ($n) => str_replace('_', ' ', $n), $names);
                if (in_array($t, $names, true) && ! in_array($column, $map, true)) {
                    $map[$i] = $column;
                    break;
                }
            }
        }

        return $map;
    }

    private function clean(string $value): string
    {
        // Convert from Windows-1252 if Excel saved it that way, then trim.
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        }

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private function checkRow(int $line, array $v, Collection $categories, Collection $rules, array $existing, array &$seen): array
    {
        $errors = [];
        $warnings = [];

        $name = $v['name'] ?? '';
        $manufacturer = ($v['manufacturer'] ?? '') ?: null;
        if ($name === '') {
            $errors[] = 'Name is missing.';
        } elseif (mb_strlen($name) > 255) {
            $errors[] = 'Name is longer than 255 characters.';
        }

        // Category: match by name, ignoring case and a trailing "s" ("Tablets" = "Tablet").
        $categoryId = null;
        $categoryText = $v['category'] ?? '';
        if ($categoryText !== '') {
            $want = rtrim(Str::lower($categoryText), 's');
            $match = $categories->first(fn ($c) => rtrim(Str::lower($c->name), 's') === $want);
            if ($match) {
                $categoryId = $match->id;
            } else {
                $errors[] = "Unknown category \"{$categoryText}\". Use one of: ".$categories->pluck('name')->implode(', ').'.';
            }
        }

        // Schedule: blank = OTC; accepts "Schedule H", "h1"...
        $schedule = Str::upper(trim(preg_replace('/^schedule\s*/i', '', $v['drug_schedule'] ?? '')));
        if ($schedule === '') {
            $schedule = 'OTC';
        } elseif (! in_array($schedule, self::SCHEDULES, true)) {
            $errors[] = "Unknown schedule \"{$v['drug_schedule']}\". Use OTC, H, H1, X or G.";
        }

        // HSN: digits only, 4 to 8 of them.
        $hsn = HsnGstRate::normalize($v['hsn_code'] ?? '');
        if (($v['hsn_code'] ?? '') !== '' && (strlen($hsn) < 4 || strlen($hsn) > 8)) {
            $errors[] = "HSN \"{$v['hsn_code']}\" should be 4 to 8 digits.";
        }
        if ($hsn === '') {
            $warnings[] = 'No HSN code: GST cannot be checked.';
        }

        // GST: blank = take it from the HSN rule; otherwise must be a current slab.
        $rule = $hsn !== '' ? HsnGstRate::pick($rules, $hsn) : null;
        $gstText = str_replace('%', '', $v['gst_rate'] ?? '');
        $gst = null;
        if (trim($gstText) === '') {
            if ($rule) {
                $gst = $rule->gst_rate;
                $warnings[] = "GST filled from HSN {$rule->hsn_prefix}* rule: {$rule->gst_rate}%.";
            } else {
                $errors[] = 'GST is missing and there is no HSN rule to fill it.';
            }
        } elseif (! Gst::isSlab($gstText)) {
            $errors[] = "GST \"{$v['gst_rate']}\" is not a current slab (".implode(', ', Gst::SLABS).').';
        } else {
            $gst = (float) $gstText;
            if ($rule && abs($gst - $rule->gst_rate) > 0.001) {
                $warnings[] = "GST {$gst}% differs from the HSN {$rule->hsn_prefix}* rule ({$rule->gst_rate}%). Check it.";
            }
        }

        $status = $errors ? 'error' : 'new';
        if (! $errors) {
            $key = self::key($name, $manufacturer);
            if (isset($existing[$key])) {
                $status = 'duplicate';
                $warnings[] = 'Already in the catalogue: skipped.';
            } elseif (isset($seen[$key])) {
                $status = 'duplicate';
                $warnings[] = "Same as row {$seen[$key]} in this file: skipped.";
            } else {
                $seen[$key] = $line;
            }
        }

        return [
            'line' => $line,
            'status' => $status,
            'errors' => $errors,
            'warnings' => $warnings,
            'data' => [
                'name' => $name,
                'salt_composition' => ($v['salt_composition'] ?? '') ?: null,
                'manufacturer' => $manufacturer,
                'category' => $categoryId ? $categories->firstWhere('id', $categoryId)->name : null,
                'medicine_category_id' => $categoryId,
                'hsn_code' => $hsn ?: null,
                'gst_rate' => $gst,
                'drug_schedule' => $schedule,
                'description' => ($v['description'] ?? '') ?: null,
            ],
        ];
    }
}
