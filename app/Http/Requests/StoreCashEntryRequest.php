<?php

namespace App\Http\Requests;

use App\Models\Batch;
use App\Models\CashEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Expenses, the owner's own money, and moves between cash and bank. Access is checked in FinanceController. */
class StoreCashEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Only expenses can be edited, and they stay expenses.
            'kind' => ['required', Rule::in($this->route('entry') ? [CashEntry::EXPENSE] : [CashEntry::EXPENSE, CashEntry::OWNER_IN, CashEntry::OWNER_OUT, CashEntry::TRANSFER])],
            'category' => ['exclude_unless:kind,'.CashEntry::EXPENSE, 'required', Rule::in(CashEntry::CATEGORIES)],
            'account' => ['required', Rule::in($this->input('kind') === CashEntry::EXPENSE ? [...CashEntry::ACCOUNTS, CashEntry::ON_CREDIT] : CashEntry::ACCOUNTS)],
            'debt_id' => ['nullable', 'required_if:account,'.CashEntry::ON_CREDIT, Rule::exists('debts', 'id')->where('shop_id', (int) session()->get('current_shop'))],
            'amount' => 'required|numeric|decimal:0,2|min:0.01|max:999999999',
            'entry_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.Batch::today()->toDateString()],
            'paid_to' => 'nullable|string|max:255',
            'note' => ['nullable', Rule::requiredIf($this->input('kind') === CashEntry::EXPENSE && $this->input('category') === 'Other'), 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('account') !== CashEntry::ON_CREDIT) {
            $this->merge(['debt_id' => null]);
        }
    }

    public function messages(): array
    {
        return [
            'entry_on.before_or_equal' => "The date can't be in the future.",
            'category.required' => 'Choose what the money was for.',
            'note.required' => 'Write what this expense was for.',
        ];
    }
}
