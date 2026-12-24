<?php

namespace App\Http\Controllers;

use App\Http\Requests\PricingFormulaRequest;
use App\Models\PricingFormula;
use App\Models\PricingFormulaChange;
use App\Models\Shop;
use App\Services\PricingFormulaService;
use App\Support\Pricing\Formula;
use App\Support\Pricing\FormulaException;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Shop owners: formulas that price batches without a price of their own. */
class PricingFormulaController extends Controller
{
    public function __construct(private PricingFormulaService $service)
    {
    }

    public function index()
    {
        $shop = $this->shop();
        $active = $shop->activeFormula();

        return Inertia::render('PricingFormula/Index', [
            'formulas' => $shop->pricingFormulas()->orderBy('name')->get()->map(fn (PricingFormula $f) => [
                'id' => $f->id, 'name' => $f->name, 'expression' => $f->expression,
                'active' => $f->id === $active?->id,
            ]),
            'changes' => PricingFormulaChange::with('user:id,name')->where('shop_id', $shop->id)
                ->latest('id')->limit(20)->get()->map(fn (PricingFormulaChange $c) => [
                    'id' => $c->id, 'action' => $c->action, 'name' => $c->name, 'expression' => $c->expression,
                    'user' => $c->user?->name, 'at' => $c->created_at,
                ]),
            'isWholesale' => $shop->isWholesale(),
            'gstRegistered' => $shop->isGstRegistered(),
            'variables' => Formula::VARIABLES,
            'functions' => array_keys(Formula::FUNCTIONS),
        ]);
    }

    public function store(PricingFormulaRequest $request)
    {
        $this->service->save($this->shop(), $request->validated());

        return back()->with('success', 'Formula saved.');
    }

    public function update(PricingFormulaRequest $request, PricingFormula $pricingFormula)
    {
        $this->service->save($this->shop($pricingFormula), $request->validated(), $pricingFormula);

        return back()->with('success', 'Formula updated.');
    }

    public function destroy(PricingFormula $pricingFormula)
    {
        $shop = $this->shop($pricingFormula);
        if ($shop->activeFormula()?->id === $pricingFormula->id) {
            return back()->with('error', 'This formula is in use. Stop using it before deleting it.');
        }
        $this->service->delete($pricingFormula);

        return back()->with('success', 'Formula deleted.');
    }

    public function activate(PricingFormula $pricingFormula)
    {
        $this->service->activate($this->shop($pricingFormula), $pricingFormula);

        return back()->with('success', "Prices now use \"{$pricingFormula->name}\".");
    }

    public function deactivate()
    {
        $shop = $this->shop();
        $this->service->deactivate($shop);

        return back()->with('success', $shop->isWholesale() ? 'Wholesale rates are back to MRP less margin.' : 'Prices are back to MRP.');
    }

    /** Effect of a formula that may not be saved yet, on this shop's stock and on one example. */
    public function preview(Request $request)
    {
        $shop = $this->shop();
        $data = $request->validate([
            'expression' => 'nullable|string|max:'.(Formula::MAX_LENGTH * 2),
            'mrp' => 'nullable|numeric|min:0', 'cost' => 'nullable|numeric|min:0', 'gst' => 'nullable|numeric|min:0|max:100',
        ]);
        $expression = (string) ($data['expression'] ?? '');

        try {
            Formula::parse($expression);
        } catch (FormulaException $e) {
            return response()->json(['error' => $e->getMessage()]);
        }

        return response()->json([
            'error' => null,
            'example' => (new PricingFormula(['expression' => $expression]))
                ->rateFor((float) ($data['mrp'] ?? 0), (float) ($data['cost'] ?? 0), (float) ($data['gst'] ?? 0), $shop->pricesIncludeTax()),
        ] + $this->service->preview($shop, $expression));
    }

    /** The active shop, if this user may set its prices (and, when given, the formula belongs to it). */
    private function shop(?PricingFormula $formula = null): Shop
    {
        $shop = Shop::find((int) session()->get('current_shop'));
        abort_unless($shop && auth()->user()->canManagePricing($shop), 403, 'Only the shop owner can manage pricing formulas.');
        abort_if($formula && (int) $formula->shop_id !== $shop->id, 404);

        return $shop;
    }
}
