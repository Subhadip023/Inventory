<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Support\Pricing\Formula;
use App\Support\Pricing\FormulaException;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used for both create and update. */
class PricingFormulaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $shop = Shop::find((int) session()->get('current_shop'));

        return $shop !== null && $this->user()->canManagePricing($shop);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100',
                Rule::unique('pricing_formulas')
                    ->where('shop_id', (int) session()->get('current_shop'))
                    ->ignore($this->route('pricingFormula')?->id)],
            'expression' => ['required', 'string', 'max:'.Formula::MAX_LENGTH, function (string $attribute, mixed $value, Closure $fail) {
                try {
                    Formula::parse((string) $value);
                } catch (FormulaException $e) {
                    $fail($e->getMessage());
                }
            }],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'This shop already has a formula with this name.'];
    }
}
