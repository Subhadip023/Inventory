<?php

namespace App\Http\Requests;

use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;

/** Where the cash book starts. Access is checked in FinanceController. */
class CashBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'starts_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.Batch::today()->toDateString()],
            'opening_cash' => 'required|numeric|decimal:0,2|min:0|max:999999999',
            // An overdraft is below zero.
            'opening_bank' => 'required|numeric|decimal:0,2|min:-999999999|max:999999999',
        ];
    }

    public function messages(): array
    {
        return ['starts_on.before_or_equal' => "The date can't be in the future."];
    }
}
