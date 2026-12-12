<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is done in the controller via CustomerPolicy.
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'mode' => ['required', 'in:cash,online'],
            'reference_no' => ['nullable', 'string', 'max:255'],
        ];
    }
}
