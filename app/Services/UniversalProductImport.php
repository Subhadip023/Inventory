<?php

namespace App\Services;

use App\Models\HsnGstRate;
use App\Models\Manufacturer;
use App\Models\MedicineCategory;
use App\Models\UniversalProduct;
use App\Support\Gst;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * CSV import for the master catalogue (universal_products).
 *
 * preview() checks every row without saving; import() saves only the rows marked "new".
 * Duplicates (same name + manufacturer, ignoring case, spaces and punctuation) are skipped,
 * both against the catalogue and within the file.
 *
 * Works with real-world files: header spellings from public medicine datasets and distributor
 * exports, comma / semicolon / tab / pipe separators, UTF-16 ("Unicode Text") files, and title
 * lines above the header.
 *
 * Options:
 *  - default_hsn        HSN used for rows that have none (e.g. 30049099), so GST can be filled.
 *  - create_categories  add dosage forms that aren't categories yet (otherwise they're errors).
 *  - skip_discontinued  skip rows whose status says discontinued/inactive.
 */
class UniversalProductImport
{
    public const COLUMNS = ['name', 'salt_composition', 'manufacturer', 'category', 'hsn_code', 'gst_rate', 'drug_schedule', 'description'];

    private const SCHEDULES = ['OTC', 'H', 'H1', 'X', 'G'];

    /** Header spellings people actually use (public datasets, distributor exports, Excel sheets). */
    private const ALIASES = [
        'name' => ['name', 'product', 'product name', 'medicine', 'medicine name', 'item', 'item name', 'brand', 'brand name', 'drug', 'drug name', 'title', 'sku name'],
        'salt_composition' => ['salt', 'salt composition', 'composition', 'short composition', 'short composition1', 'generic', 'generic name', 'molecule'],
        'manufacturer' => ['manufacturer', 'mfr', 'mfg', 'company', 'manufacturer name', 'make', 'marketer', 'marketed by'],
        'category' => ['category', 'form', 'dosage form', 'type', 'medicine category'],
        'hsn_code' => ['hsn', 'hsn code', 'hsn/sac', 'hsn sac'],
        'gst_rate' => ['gst', 'gst rate', 'gst %', 'gst%', 'gst percent', 'gst percentage', 'tax', 'tax %', 'igst', 'igst %'],
        'drug_schedule' => ['schedule', 'drug schedule', 'sch'],
        'description' => ['description', 'desc', 'notes', 'indication', 'indications', 'uses'],
        'status' => ['status', 'is discontinued', 'discontinued'],
    ];

    private const DISCONTINUED = ['discontinued', 'inactive', 'banned', 'withdrawn', 'true', 'yes', '1'];

    private array $options = [];

    private array $ctx = [];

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
     * Only a sample of rows (errors first) is returned for display, with exact counts for all.
     *
     * @return array{rows: array, summary: array, truncated: bool, new_categories: array}
     */
    public function preview(UploadedFile $file, array $options = []): array
    {
        $this->start($options);
        $limits = config('imports.universal_products.preview_samples') + ['skipped' => 100];

        $summary = ['total' => 0, 'new' => 0, 'duplicate' => 0, 'skipped' => 0, 'error' => 0];
        $samples = ['error' => [], 'new' => [], 'duplicate' => [], 'skipped' => []];

        $this->eachRow($file, function (int $line, array $values) use (&$summary, &$samples, $limits) {
            $row = $this->checkRow($line, $values);
            $summary['total']++;
            $summary[$row['status']]++;
            if (count($samples[$row['status']]) < $limits[$row['status']]) {
                $samples[$row['status']][] = $row;
            }
        });

        $rows = array_merge(...array_values($samples));
        usort($rows, fn ($a, $b) => $a['line'] <=> $b['line']);

        return [
            'rows' => $rows,
            'summary' => $summary,
            'truncated' => count($rows) < $summary['total'],
            'new_categories' => array_values($this->ctx['new_categories']),
        ];
    }

    /**
     * Save the rows that preview() marks "new", in batches.
     *
     * @return array{created: int, duplicate: int, skipped: int, error: int, categories: int}
     */
    public function import(UploadedFile $file, bool $verified, array $options = []): array
    {
        $this->start($options);
        $slugs = UniversalProduct::query()->whereNotNull('slug')->pluck('slug')->flip()->all();
        $chunkSize = config('imports.universal_products.chunk');

        $counts = ['created' => 0, 'duplicate' => 0, 'skipped' => 0, 'error' => 0, 'categories' => 0];
        $buffer = [];
        $now = now();

        DB::transaction(function () use ($file, $verified, &$slugs, &$counts, &$buffer, $chunkSize, $now) {
            $flush = function () use (&$buffer) {
                if ($buffer) {
                    UniversalProduct::insert($buffer);
                    $buffer = [];
                }
            };

            $this->eachRow($file, function (int $line, array $values) use (&$slugs, &$counts, &$buffer, $flush, $chunkSize, $verified, $now) {
                $row = $this->checkRow($line, $values);
                if ($row['status'] !== 'new') {
                    $counts[$row['status']]++;

                    return;
                }

                $d = $row['data'];
                $categoryId = $d['medicine_category_id'];
                if (! $categoryId && $d['category']) {
                    $categoryId = $this->createCategory($d['category']);
                    $counts['categories'] = count($this->ctx['created_categories']);
                }

                $manufacturer = $this->manufacturer($d['manufacturer']);

                $buffer[] = [
                    'name' => $d['name'],
                    'slug' => $this->claimSlug($d['name'], $manufacturer['name'], $slugs),
                    'salt_composition' => $d['salt_composition'],
                    'manufacturer' => $manufacturer['name'],
                    'manufacturer_id' => $manufacturer['id'],
                    'medicine_category_id' => $categoryId,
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

    /** Same product = same name + manufacturer, ignoring case, spaces and punctuation ("DOLO-650" = "Dolo 650"). */
    public static function key(?string $name, ?string $manufacturer): string
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $s)));

        return $norm($name).'|'.$norm($manufacturer);
    }

    private function start(array $options): void
    {
        @set_time_limit(0);
        if ($this->memoryLimitBytes() < 512 * 1024 * 1024) {
            @ini_set('memory_limit', '512M');
        }

        $defaultHsn = HsnGstRate::normalize($options['default_hsn'] ?? '');
        if ($defaultHsn !== '' && (strlen($defaultHsn) < 4 || strlen($defaultHsn) > 8)) {
            throw ValidationException::withMessages(['default_hsn' => 'Default HSN should be 4 to 8 digits.']);
        }
        $this->options = [
            'default_hsn' => $defaultHsn,
            'create_categories' => (bool) ($options['create_categories'] ?? false),
            'skip_discontinued' => (bool) ($options['skip_discontinued'] ?? true),
        ];

        $categories = [];
        foreach (MedicineCategory::all(['id', 'name']) as $c) {
            $categories[self::categoryKey($c->name)] = ['id' => $c->id, 'name' => $c->name];
        }

        $this->ctx = [
            'categories' => $categories,
            'rules' => HsnGstRate::all(),
            // A shop's private product must not keep the same one out of the catalogue.
            'existing' => UniversalProduct::where('is_active', true)->toBase()->select(['name', 'manufacturer'])->cursor()
                ->mapWithKeys(fn ($p) => [self::key($p->name, $p->manufacturer) => true])
                ->all(),
            'seen' => [],
            'manufacturers' => [],       // slug => [id, name], resolved during import
            'disabled_manufacturers' => Manufacturer::where('is_active', false)->pluck('name', 'slug')->all(),
            'new_categories' => [],      // key => display name, found in this file
            'created_categories' => [],  // key => id, created during import
        ];
    }

    /** "Tablets", "TABLET" and "tablet" are the same category. */
    private static function categoryKey(string $name): string
    {
        return rtrim(Str::lower(trim($name)), 's');
    }

    private function createCategory(string $name): int
    {
        $key = self::categoryKey($name);
        if (! isset($this->ctx['created_categories'][$key])) {
            $this->ctx['created_categories'][$key] = MedicineCategory::firstOrCreate(['name' => $name])->id;
        }

        return $this->ctx['created_categories'][$key];
    }

    /**
     * Existing manufacturer for this name (any case/punctuation), created if new.
     * Bulk insert skips model events, so the link is set here. One query per name.
     */
    private function manufacturer(?string $name): array
    {
        $name = Manufacturer::cleanName($name);
        if ($name === null) {
            return ['id' => null, 'name' => null];
        }
        $slug = Manufacturer::slugFor($name);
        if (! isset($this->ctx['manufacturers'][$slug])) {
            $m = Manufacturer::resolve($name);
            $this->ctx['manufacturers'][$slug] = ['id' => $m->id, 'name' => $m->name];
        }

        return $this->ctx['manufacturers'][$slug];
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

    /**
     * Call $onRow(line, [column => value]) for every non-blank row, reading the file as a stream.
     */
    private function eachRow(UploadedFile $file, callable $onRow): void
    {
        $path = $this->utf8Path($file);
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw ValidationException::withMessages(['file' => 'Could not read the file.']);
        }

        try {
            $delimiter = $this->detectDelimiter($handle);

            // The header is the first of the first 10 lines that has a name column
            // (some exports put a title line above it).
            $map = null;
            $firstHeader = null;
            $line = 0;
            while ($line < 10 && ($cells = fgetcsv($handle, null, $delimiter)) !== false) {
                $line++;
                if (count(array_filter($cells, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }
                $cells[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $cells[0]); // BOM
                $firstHeader ??= $cells;
                $candidate = $this->mapHeader($cells);
                if (in_array('name', $candidate, true)) {
                    $map = $candidate;
                    break;
                }
            }

            if ($firstHeader === null) {
                throw ValidationException::withMessages(['file' => 'The file is empty.']);
            }
            if ($map === null) {
                $found = collect($firstHeader)->map(fn ($c) => trim((string) $c))->filter()->take(15)->implode(', ');
                throw ValidationException::withMessages(['file' => 'No product name column found. Columns in your file: '.$found
                    .'. Rename the product name column to "name" (other accepted titles: product name, brand name, medicine name, item name).']);
            }

            $maxRows = config('imports.universal_products.max_rows');
            $count = 0;
            while (($values = fgetcsv($handle, null, $delimiter)) !== false) {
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
            if ($path !== $file->getRealPath()) {
                @unlink($path);
            }
        }
    }

    /** Excel "Unicode Text" saves UTF-16: convert it to a UTF-8 temp file. */
    private function utf8Path(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $head = (string) file_get_contents($path, false, null, 0, 2);
        $from = match ($head) {
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
            default => null,
        };
        if (! $from) {
            return $path;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($tmp, mb_convert_encoding(substr((string) file_get_contents($path), 2), 'UTF-8', $from));

        return $tmp;
    }

    /** Comma, semicolon, tab or pipe: whichever appears most in the first lines. */
    private function detectDelimiter($handle): string
    {
        $sample = '';
        for ($i = 0; $i < 5 && ($l = fgets($handle)) !== false; $i++) {
            $sample .= $l;
        }
        rewind($handle);

        $counts = [];
        foreach ([',', ';', "\t", '|'] as $d) {
            $counts[$d] = substr_count($sample, $d);
        }
        arsort($counts);

        return reset($counts) > 0 ? array_key_first($counts) : ',';
    }

    /** @return array<int, string> column index => our column name (unknown columns are ignored) */
    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $title) {
            $t = Str::lower(trim(preg_replace('/\s+/', ' ', str_replace(['_', '.', '(', ')'], ' ', (string) $title))));
            foreach (self::ALIASES as $column => $names) {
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

    private function checkRow(int $line, array $v): array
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
        $newCategoryKey = null;
        $categoryId = null;
        $categoryName = null;
        $categoryText = $v['category'] ?? '';
        if ($categoryText !== '') {
            $key = self::categoryKey($categoryText);
            if (isset($this->ctx['categories'][$key])) {
                $categoryId = $this->ctx['categories'][$key]['id'];
                $categoryName = $this->ctx['categories'][$key]['name'];
            } elseif ($this->options['create_categories']) {
                // Listed as "to be created" only if this row is actually imported (see below).
                $categoryName = Str::title(Str::lower($categoryText));
                $newCategoryKey = $key;
            } else {
                $errors[] = "Unknown category \"{$categoryText}\". Use one of: "
                    .collect($this->ctx['categories'])->pluck('name')->implode(', ').', or tick "Add missing categories".';
            }
        }

        // Schedule: blank = OTC; accepts "Schedule H", "h1"...
        $schedule = Str::upper(trim(preg_replace('/^schedule\s*/i', '', $v['drug_schedule'] ?? '')));
        if ($schedule === '') {
            $schedule = 'OTC';
        } elseif (! in_array($schedule, self::SCHEDULES, true)) {
            $errors[] = "Unknown schedule \"{$v['drug_schedule']}\". Use OTC, H, H1, X or G.";
        }

        // HSN: digits only, 4 to 8 of them. Blank = the default HSN, if one was given.
        $hsnText = $v['hsn_code'] ?? '';
        $hsn = HsnGstRate::normalize($hsnText);
        if ($hsnText !== '' && (strlen($hsn) < 4 || strlen($hsn) > 8)) {
            $errors[] = "HSN \"{$hsnText}\" should be 4 to 8 digits.";
        }
        if ($hsn === '' && $this->options['default_hsn'] !== '') {
            $hsn = $this->options['default_hsn'];
            $warnings[] = "No HSN in file: default {$hsn} used.";
        } elseif ($hsn === '') {
            $warnings[] = 'No HSN code: GST cannot be checked.';
        }

        // GST: blank = take it from the HSN rule; otherwise must be a current slab.
        $rule = $hsn !== '' ? HsnGstRate::pick($this->ctx['rules'], $hsn) : null;
        $gstText = str_replace('%', '', $v['gst_rate'] ?? '');
        $gst = null;
        if (trim($gstText) === '') {
            if ($rule) {
                $gst = $rule->gst_rate;
                $warnings[] = "GST filled from HSN {$rule->hsn_prefix}* rule: {$rule->gst_rate}%.";
            } else {
                $errors[] = $hsn === ''
                    ? 'GST and HSN are both missing. Fill one in the file, or set a default HSN.'
                    : "GST is missing and there is no rule for HSN {$hsn}. Add one under GST by HSN.";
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

        // Discontinued medicines aren't worth adding to the catalogue.
        $statusText = Str::lower(trim($v['status'] ?? ''));
        if ($status === 'new' && $this->options['skip_discontinued'] && in_array($statusText, self::DISCONTINUED, true)) {
            $status = 'skipped';
            $warnings[] = 'Discontinued: skipped.';
        }

        // A manufacturer switched off under Manufacturers no longer sells: don't add its products.
        $disabledAs = $manufacturer !== null
            ? ($this->ctx['disabled_manufacturers'][Manufacturer::slugFor($manufacturer)] ?? null)
            : null;
        if ($status === 'new' && $disabledAs !== null) {
            $status = 'skipped';
            $warnings[] = "Manufacturer {$disabledAs} is disabled: skipped.";
        }

        if ($status === 'new') {
            $key = self::key($name, $manufacturer);
            if (isset($this->ctx['existing'][$key])) {
                $status = 'duplicate';
                $warnings[] = 'Already in the catalogue: skipped.';
            } elseif (isset($this->ctx['seen'][$key])) {
                $status = 'duplicate';
                $warnings[] = "Same as row {$this->ctx['seen'][$key]} in this file: skipped.";
            } else {
                $this->ctx['seen'][$key] = $line;
            }
        }

        if ($status === 'new' && $newCategoryKey !== null) {
            $this->ctx['new_categories'][$newCategoryKey] ??= $categoryName;
            $warnings[] = "New category \"{$categoryName}\" will be created.";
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
                'category' => $categoryName,
                'medicine_category_id' => $categoryId,
                'hsn_code' => $hsn ?: null,
                'gst_rate' => $gst,
                'drug_schedule' => $schedule,
                'description' => ($v['description'] ?? '') ?: null,
            ],
        ];
    }
}
