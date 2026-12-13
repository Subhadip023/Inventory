<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Manufacturer;
use App\Models\UniversalProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ManufacturerController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:100',
            'status' => 'nullable|in:all,active,disabled',
        ]);
        $search = trim((string) $request->input('search'));
        $status = $request->input('status', 'all');

        $manufacturers = Manufacturer::query()
            ->withCount('universalProducts')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.self::escapeLike($search).'%'))
            ->when($status !== 'all', fn ($q) => $q->where('is_active', $status === 'active'))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('SuperAdmin/Manufacturers/Index', [
            'manufacturers' => $manufacturers,
            'filters' => ['search' => $search, 'status' => $status],
        ]);
    }

    public function store(Request $request)
    {
        $name = $this->validName($request);
        Manufacturer::create(['name' => $name, 'slug' => Manufacturer::slugFor($name)]);
        log_user_activity('manufacturers', "Created manufacturer {$name}");

        return back()->with('success', 'Manufacturer added.');
    }

    /** Rename. The products' copy of the name follows (see Manufacturer::booted). */
    public function update(Request $request, Manufacturer $manufacturer)
    {
        $name = $this->validName($request, $manufacturer);
        $old = $manufacturer->name;
        $manufacturer->update(['name' => $name, 'slug' => Manufacturer::slugFor($name)]);
        log_user_activity('manufacturers', "Renamed manufacturer {$old} to {$name}");

        return back()->with('success', 'Manufacturer renamed.');
    }

    /**
     * Disable when the company stops selling: its products disappear from shops'
     * product search and can't be newly assigned. Stock, bills and the catalogue
     * entries stay; enabling brings everything back.
     */
    public function toggle(Manufacturer $manufacturer)
    {
        $manufacturer->update(['is_active' => ! $manufacturer->is_active]);
        $state = $manufacturer->is_active ? 'Enabled' : 'Disabled';
        log_user_activity('manufacturers', "{$state} manufacturer {$manufacturer->name}");

        return back()->with('success', "{$manufacturer->name} ".strtolower($state).'.');
    }

    /** Move every product of this manufacturer to another one, then delete it. */
    public function merge(Request $request, Manufacturer $manufacturer)
    {
        $data = $request->validate([
            'target_id' => ['required', 'integer', 'exists:manufacturers,id', 'not_in:'.$manufacturer->id],
        ], [
            'target_id.required' => 'Choose the manufacturer to merge into.',
            'target_id.not_in' => 'Choose a different manufacturer.',
        ]);
        $target = Manufacturer::findOrFail($data['target_id']);

        $moved = DB::transaction(function () use ($manufacturer, $target) {
            $moved = UniversalProduct::where('manufacturer_id', $manufacturer->id)
                ->update(['manufacturer_id' => $target->id, 'manufacturer' => $target->name]);
            $manufacturer->delete();

            return $moved;
        });
        log_user_activity('manufacturers', "Merged manufacturer {$manufacturer->name} into {$target->name} ({$moved} products)");

        return back()->with('success', "Merged into {$target->name}: {$moved} product(s) moved.");
    }

    /** Only an unused manufacturer can be deleted; otherwise merge it. */
    public function destroy(Manufacturer $manufacturer)
    {
        $count = $manufacturer->universalProducts()->count();
        if ($count > 0) {
            throw ValidationException::withMessages([
                'manufacturer' => "{$manufacturer->name} has {$count} product(s). Merge it into another manufacturer instead.",
            ]);
        }
        $manufacturer->delete();
        log_user_activity('manufacturers', "Deleted manufacturer {$manufacturer->name}");

        return back()->with('success', 'Manufacturer deleted.');
    }

    /**
     * Manufacturers matching the typed text, for the searchable pickers.
     * The catalogue can hold thousands, so never send the whole list.
     */
    public function search(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100', 'active_only' => 'nullable|boolean']);
        $q = trim((string) $request->input('q'));
        $like = self::escapeLike($q);

        $results = Manufacturer::query()
            // Pickers that assign a manufacturer offer only active ones.
            ->when($request->boolean('active_only'), fn ($query) => $query->active())
            ->when($q !== '', fn ($query) => $query
                ->where('name', 'like', "%{$like}%")
                // Names starting with the text first: "cip" => Cipla before Medicip.
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', ["{$like}%"]))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name', 'is_active']);

        return response()->json(['data' => $results]);
    }

    /** Clean, required name that isn't another manufacturer under a different spelling. */
    private function validName(Request $request, ?Manufacturer $current = null): string
    {
        $request->validate(['name' => 'required|string|max:255']);
        $name = Manufacturer::cleanName($request->input('name'));

        $clash = Manufacturer::where('slug', Manufacturer::slugFor((string) $name))
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->first();
        if ($clash) {
            throw ValidationException::withMessages([
                'name' => $current
                    ? "\"{$clash->name}\" already exists. Use Merge to combine them."
                    : "\"{$clash->name}\" already exists.",
            ]);
        }

        return $name;
    }

    private static function escapeLike(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }
}
