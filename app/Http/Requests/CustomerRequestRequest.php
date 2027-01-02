<?php

namespace App\Http\Requests;

use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A phone order; used for both create and update. Access is checked in OrderBookController. */
class CustomerRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $editing = $this->route('customerRequest');

        return [
            // Whose order it is never changes: its bills are that customer's.
            'customer_id' => $editing ? 'exclude' : ['required', 'integer', Rule::exists('customers', 'id')->where('shop_id', (int) session()->get('current_shop'))],
            // One already past may stay when the rest is edited.
            'needed_by' => ['nullable', 'date_format:Y-m-d', ...($editing ? [] : ['after_or_equal:'.Batch::today()->toDateString()])],
            'note' => 'nullable|string|max:500',
            'items' => 'required|array|min:1|max:200',
            'items.*.universal_product_id' => ['nullable', 'integer', 'distinct', Rule::exists('universal_products', 'id')->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('shop_id', (int) session()->get('current_shop'))))],
            'items.*.name' => 'nullable|required_without:items.*.universal_product_id|string|max:255',
            'items.*.quantity' => 'required|integer|min:1|max:1000000',
            'items.*.promised_price' => 'nullable|numeric|min:0|max:9999999',
        ];
    }

    public function messages(): array
    {
        return [
            'customer_id.required' => 'Choose the customer.',
            'needed_by.after_or_equal' => 'This date is already past.',
            'items.required' => 'Add at least one medicine.',
            'items.*.universal_product_id.distinct' => 'This medicine is on the order twice. Put the full quantity on one line.',
            'items.*.name.required_without' => 'Choose a medicine, or type its name.',
            'items.*.quantity.*' => 'Enter how many they want.',
        ];
    }
}
