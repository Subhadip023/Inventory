<?php

namespace App\Http\Controllers;

use App\Models\HsnGstRate;
use App\Models\UniversalProduct;
use App\Support\Gst;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Super admin: HSN -> GST rate rules, suggestions, and bulk-updating the catalogue
 * when rates change (e.g. the 22 Sep 2025 rationalisation).
 */
class HsnGstRateController extends Controller
{
    public function index()
    {
        $rules = HsnGstRate::orderBy('hsn_prefix')->orderByDesc('effective_from')->get();

        return Inertia::render('SuperAdmin/GstRates', [
            'rules' => $rules->map(fn (HsnGstRate $r) => [
                'id' => $r->id,
                'hsn_prefix' => $r->hsn_prefix,
                'gst_rate' => $r->gst_rate,
                'description' => $r->description,
                'effective_from' => $r->effective_from->toDateString(),
                'in_force' => $r->effective_from->lte(Carbon::today()),
                'mismatches' => $this->mismatches($r)->count(),
            ]),
            'slabs' => Gst::SLABS,
        ]);
    }

    public function store(Request $request)
    {
        HsnGstRate::create($this->validated($request));

        return back()->with('success', 'GST rule saved.');
    }

    public function update(Request $request, HsnGstRate $hsnGstRate)
    {
        $hsnGstRate->update($this->validated($request, $hsnGstRate));

        return back()->with('success', 'GST rule updated.');
    }

    public function destroy(HsnGstRate $hsnGstRate)
    {
        $hsnGstRate->delete();

        return back()->with('success', 'GST rule deleted.');
    }

    /** Products this rule would change, so the admin can check before applying. */
    public function preview(HsnGstRate $hsnGstRate)
    {
        $items = $this->mismatches($hsnGstRate);

        return response()->json([
            'count' => $items->count(),
            'items' => $items->take(200)->map(fn (UniversalProduct $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'manufacturer' => $p->manufacturer,
                'hsn_code' => $p->hsn_code,
                'from' => $p->gst_rate === null ? null : (float) $p->gst_rate,
                'to' => $hsnGstRate->gst_rate,
            ])->values(),
        ]);
    }

    /** Set every matching catalogue product to the rule's rate. */
    public function apply(HsnGstRate $hsnGstRate)
    {
        if ($hsnGstRate->effective_from->gt(Carbon::today())) {
            return back()->with('error', 'This rate starts on '.$hsnGstRate->effective_from->format('d M Y').'. Apply it on or after that date.');
        }

        $ids = $this->mismatches($hsnGstRate)->pluck('id');
        DB::transaction(function () use ($ids, $hsnGstRate) {
            $ids->chunk(500)->each(fn ($chunk) => UniversalProduct::whereIn('id', $chunk)
                ->update(['gst_rate' => $hsnGstRate->gst_rate, 'updated_at' => now()]));
        });

        log_user_activity('universal_products', "Applied GST {$hsnGstRate->gst_rate}% to {$ids->count()} products with HSN {$hsnGstRate->hsn_prefix}*");

        return back()->with('success', $ids->count().' products updated to '.$hsnGstRate->gst_rate.'% GST.');
    }

    /** Suggested rate for an HSN code (used by the product form). */
    public function suggest(Request $request)
    {
        $request->validate(['hsn' => 'nullable|string|max:20']);
        $rule = HsnGstRate::ruleFor($request->input('hsn'));

        return response()->json($rule ? [
            'gst_rate' => $rule->gst_rate,
            'hsn_prefix' => $rule->hsn_prefix,
            'description' => $rule->description,
        ] : null);
    }

    /**
     * Catalogue products whose HSN is governed by this rule today (no longer prefix overrides it)
     * and whose GST rate differs from it.
     */
    private function mismatches(HsnGstRate $rule): Collection
    {
        if ($rule->effective_from->gt(Carbon::today())) {
            return collect();
        }

        $rules = HsnGstRate::where('hsn_prefix', 'like', substr($rule->hsn_prefix, 0, 2).'%')->get();

        return UniversalProduct::query()
            ->whereNotNull('hsn_code')
            ->whereRaw("REPLACE(hsn_code, ' ', '') LIKE ?", [$rule->hsn_prefix.'%'])
            ->orderBy('name')
            ->get()
            ->filter(function (UniversalProduct $p) use ($rule, $rules) {
                $current = HsnGstRate::pick($rules, $p->hsn_code);

                return $current?->id === $rule->id
                    && ($p->gst_rate === null || abs((float) $p->gst_rate - $rule->gst_rate) > 0.001);
            })
            ->values();
    }

    private function validated(Request $request, ?HsnGstRate $existing = null): array
    {
        $request->merge(['hsn_prefix' => HsnGstRate::normalize($request->input('hsn_prefix'))]);

        return $request->validate([
            'hsn_prefix' => ['required', 'digits_between:2,8',
                Rule::unique('hsn_gst_rates')->where('effective_from', $request->input('effective_from'))->ignore($existing?->id)],
            'gst_rate' => ['required', 'numeric', Gst::slabRule()],
            'description' => ['nullable', 'string', 'max:255'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ], [
            'hsn_prefix.unique' => 'There is already a rule for this HSN starting on that date.',
        ]);
    }
}
