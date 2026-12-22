<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('cancel', $this->route('order'));
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason'      => 'required|string|max:255',
            // What happened to money already paid. Only needed when there is some.
            'paid_action' => 'nullable|in:refund,advance',
            'refund_mode' => 'nullable|in:cash,online',
        ];
    }

    public function messages(): array
    {
        return ['reason.required' => 'Write why this bill is being cancelled.'];
    }
}
