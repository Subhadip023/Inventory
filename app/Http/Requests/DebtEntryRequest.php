<?php

namespace App\Http\Requests;

use App\Models\Batch;
use App\Models\CashEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Money borrowed or paid back. Access is checked in DebtController. */
class DebtEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:999999999',
            'account' => ['required', Rule::in(CashEntry::ACCOUNTS)],
            'entry_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.Batch::today()->toDateString()],
            'note' => 'nullable|string|max:500',
            // Repayments only.
            'interest' => 'nullable|numeric|decimal:0,2|min:0|lte:amount',
            'next_due_on' => 'nullable|date_format:Y-m-d|after:2000-01-01',
        ];
    }

    public function messages(): array
    {
        return [
            'entry_on.before_or_equal' => "The date can't be in the future.",
            'interest.lte' => "Interest can't be more than what you paid.",
        ];
    }
}
