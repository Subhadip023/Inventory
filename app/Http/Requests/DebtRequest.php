<?php

namespace App\Http\Requests;

use App\Models\Debt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A credit card or loan, new or changed. Access is checked in DebtController. */
class DebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(Debt::KINDS)],
            'name' => 'required|string|max:255',
            'opening_owed' => 'required|numeric|decimal:0,2|min:0|max:999999999',
            'instalment' => 'nullable|numeric|decimal:0,2|min:0.01|max:999999999',
            'next_due_on' => 'nullable|date_format:Y-m-d|after:2000-01-01',
            'note' => 'nullable|string|max:500',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['opening_owed' => $this->input('opening_owed') ?? 0]);
    }
}
