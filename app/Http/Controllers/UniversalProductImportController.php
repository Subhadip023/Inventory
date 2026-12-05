<?php

namespace App\Http\Controllers;

use App\Services\UniversalProductImport;
use Illuminate\Http\Request;

/**
 * Super admin: bulk-add medicines to the master catalogue from a CSV file.
 * Upload -> preview (nothing saved) -> import the rows marked "new".
 */
class UniversalProductImportController extends Controller
{
    public function __construct(private UniversalProductImport $importer)
    {
    }

    public function template()
    {
        return response(UniversalProductImport::template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="universal-products-template.csv"',
        ]);
    }

    public function preview(Request $request)
    {
        $request->validate($this->fileRules() + $this->optionRules(), $this->messages());

        return response()->json($this->importer->preview($request->file('file'), $this->options($request)));
    }

    public function import(Request $request)
    {
        $request->validate($this->fileRules() + $this->optionRules() + ['verified' => 'boolean'], $this->messages());

        $result = $this->importer->import($request->file('file'), $request->boolean('verified', true), $this->options($request));
        log_user_activity('universal_products', "Imported {$result['created']} universal products from CSV");

        $message = "{$result['created']} products added to the catalogue.";
        if ($result['categories']) {
            $message .= " {$result['categories']} new categories added.";
        }
        if ($result['duplicate'] || $result['error'] || $result['skipped']) {
            $message .= " Skipped: {$result['duplicate']} duplicates, {$result['skipped']} discontinued, {$result['error']} with errors.";
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Upload limits: what the app allows and what this server's PHP accepts.
     * The smaller one is the real limit.
     */
    public static function limits(): array
    {
        $appMb = config('imports.universal_products.max_file_mb');
        $phpBytes = min(self::iniBytes('upload_max_filesize'), self::iniBytes('post_max_size') ?: PHP_INT_MAX);
        $phpMb = $phpBytes === PHP_INT_MAX ? null : round($phpBytes / 1024 / 1024, 1);

        return [
            'app_mb' => $appMb,
            'server_mb' => $phpMb,
            'effective_mb' => $phpMb === null ? $appMb : min($appMb, $phpMb),
            'max_rows' => config('imports.universal_products.max_rows'),
        ];
    }

    private static function iniBytes(string $key): int
    {
        $v = trim((string) ini_get($key));
        if ($v === '' || $v === '0' || $v === '-1') {
            return PHP_INT_MAX;
        }
        $n = (float) $v;

        return (int) match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }

    private function optionRules(): array
    {
        return [
            'default_hsn' => ['nullable', 'string', 'max:20'],
            'create_categories' => ['nullable', 'boolean'],
            'skip_discontinued' => ['nullable', 'boolean'],
        ];
    }

    private function options(Request $request): array
    {
        return [
            'default_hsn' => $request->input('default_hsn'),
            'create_categories' => $request->boolean('create_categories'),
            'skip_discontinued' => $request->boolean('skip_discontinued', true),
        ];
    }

    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'mimes:csv,txt', 'max:'.(config('imports.universal_products.max_file_mb') * 1024)]];
    }

    private function messages(): array
    {
        $limits = self::limits();

        return [
            'file.mimes' => 'Upload a .csv file. In Excel: File → Save As → CSV UTF-8.',
            'file.max' => 'The file is larger than '.$limits['app_mb'].' MB: split it into smaller files.',
            // PHP rejected the upload before the app saw it (upload_max_filesize / post_max_size).
            'file.uploaded' => 'The server refused the file. It accepts uploads up to '.($limits['server_mb'] ?? '?').' MB: raise upload_max_filesize and post_max_size in php.ini.',
        ];
    }
}
