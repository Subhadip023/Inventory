<?php

namespace App\Http\Requests;

use App\Support\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // shop scoping is enforced in ProductController
    }

    /**
     * Quantity is not editable here: stock is managed through batches.
     */
    public function rules(): array
    {
        return [
            'sku' => [
                'required', 'string', 'max:100',
                Rule::unique('products', 'sku')
                    ->where('shop_id', (int) session('current_shop'))
                    ->whereNull('deleted_at')
                    ->ignore($this->route('product')),
            ],
            'unit' => ['nullable', Rule::in(Unit::ALL)],
            'price' => 'required|numeric|min:0',
        ];
    }
}
