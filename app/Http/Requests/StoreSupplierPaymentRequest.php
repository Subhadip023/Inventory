<?php

namespace App\Http\Requests;

use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Access is checked in SupplierController. */
class StoreSupplierPaymentRequest extends FormRequest
{
    public const MODES = ['cash', 'online', 'cheque'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01|max:999999999',
            'mode' => ['required', Rule::in(self::MODES)],
            'reference_no' => 'nullable|string|max:255',
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()->toDateString()],
        ];
    }

    public function messages(): array
    {
        return ['paid_on.before_or_equal' => "The payment date can't be in the future."];
    }
}
