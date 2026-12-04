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
        $request->validate($this->fileRules(), $this->messages());

        return response()->json($this->importer->preview($request->file('file')));
    }

    public function import(Request $request)
    {
        $request->validate($this->fileRules() + ['verified' => 'boolean'], $this->messages());

        $result = $this->importer->import($request->file('file'), $request->boolean('verified', true));
        log_user_activity('universal_products', "Imported {$result['created']} universal products from CSV");

        $message = "{$result['created']} products added to the catalogue.";
        if ($result['duplicate'] || $result['error']) {
            $message .= " Skipped: {$result['duplicate']} duplicates, {$result['error']} with errors.";
        }

        return redirect()->back()->with('success', $message);
    }

    private function fileRules(): array
    {
        return ['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']];
    }

    private function messages(): array
    {
        return [
            'file.mimes' => 'Upload a .csv file. In Excel: File → Save As → CSV UTF-8.',
            'file.max' => 'The file is larger than 2 MB: split it into smaller files.',
        ];
    }
}
