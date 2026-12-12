<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Manufacturer;
use Illuminate\Http\Request;

class ManufacturerController extends Controller
{
    /**
     * Manufacturers matching the typed text, for the searchable pickers.
     * The catalogue can hold thousands, so never send the whole list.
     */
    public function search(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $q = trim((string) $request->input('q'));
        $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);

        $results = Manufacturer::query()
            ->when($q !== '', fn ($query) => $query
                ->where('name', 'like', "%{$like}%")
                // Names starting with the text first: "cip" => Cipla before Medicip.
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', ["{$like}%"]))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);

        return response()->json(['data' => $results]);
    }
}
