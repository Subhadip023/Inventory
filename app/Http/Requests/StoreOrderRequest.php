<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id'           => 'nullable|exists:customers,id',
            // The phone order this bill supplies.
            'customer_request_id'   => 'nullable|integer',
            'items'                 => 'required|array|min:1',
            'items.*.product'       => 'nullable|array',
            'items.*.product.value' => 'nullable|exists:products,id',
            'items.*.quantity'      => 'nullable|integer|min:1|max:100000',
            'discount'              => 'required|numeric|min:0|max:90',
            'paid_amount'           => 'nullable|numeric|min:0',
            'override_credit'       => 'nullable|boolean',
            'approve_below_cost'    => 'nullable|boolean',
            'payment_mode'          => 'nullable|in:cash,online',
            'payment_reference'     => 'nullable|string|max:255',
        ];
    }
}
