<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('returnItems', $this->route('order'));
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason'                => 'required|string|max:255',
            'items'                 => 'required|array|min:1|max:200',
            'items.*.order_item_id' => 'required|integer|distinct',
            'items.*.quantity'      => 'required|integer|min:1',
            // Never assumed: putting bad medicine back on sale is the costly mistake.
            'items.*.restock'       => 'required|boolean',
            // What happens to money beyond what is still due. Only needed when there is some.
            'paid_action'           => 'nullable|in:refund,advance',
            'refund_mode'           => 'nullable|in:cash,online',
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required'          => 'Write why the items came back.',
            'items.required'           => 'Enter how many of at least one item came back.',
            'items.*.restock.required' => 'Say whether each returned item can be sold again.',
        ];
    }
}
