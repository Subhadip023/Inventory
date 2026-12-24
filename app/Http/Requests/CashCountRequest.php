<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Access is checked in FinanceController. */
class CashCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'counted' => 'required|numeric|decimal:0,2|min:0|max:999999999',
            'note' => 'nullable|string|max:500',
        ];
    }
}
