<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // shop scoping is enforced in ProductController
    }

    public function rules(): array
    {
        return [
            'universal_product' => 'required',
            // SKUs only need to be unique within a shop.
            'sku' => [
                'required', 'string', 'max:100',
                Rule::unique('products', 'sku')->where('shop_id', (int) session('current_shop'))->whereNull('deleted_at'),
            ],
            'price' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:0',
            'description' => 'nullable|string',
        ];
    }
}
