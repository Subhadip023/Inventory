<?php

namespace App\Http\Requests;

use App\Models\Batch;
use App\Support\Gst;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Access is checked in PurchaseController. */
class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['bill_no' => trim((string) $this->input('bill_no'))]);
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('shop_id', (int) session()->get('current_shop'))],
            'bill_no' => 'required|string|max:50',
            'bill_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()->toDateString()],
            'net_amount' => 'required|numeric|min:0|max:999999999',
            'other_amount' => 'nullable|numeric|between:-9999999,9999999',
            'note' => 'nullable|string|max:255',
            'paid_amount' => 'nullable|numeric|min:0|lte:net_amount',
            'payment_mode' => ['nullable', Rule::in(StoreSupplierPaymentRequest::MODES)],
            'payment_reference' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:300',
            'items.*.universal_product_id' => 'required|integer|exists:universal_products,id',
            'items.*.batch_no' => 'required|string|max:100',
            'items.*.expiry_date' => 'required|date_format:Y-m-d|after:bill_date',
            'items.*.quantity' => 'required|integer|min:0|max:1000000',
            'items.*.free_quantity' => 'nullable|integer|min:0|max:1000000',
            'items.*.rate' => 'required|numeric|min:0|max:9999999',
            'items.*.discount' => 'nullable|numeric|min:0|max:100',
            'items.*.gst_rate' => ['required', 'numeric', Gst::slabRule()],
            'items.*.mrp' => 'required|numeric|gt:0|max:9999999',
            'items.*.selling_price' => 'nullable|numeric|min:0|max:9999999',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('items') as $n => $item) {
                if (is_array($item) && (int) ($item['quantity'] ?? 0) + (int) ($item['free_quantity'] ?? 0) < 1) {
                    $validator->errors()->add("items.{$n}.quantity", 'Enter how many came.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'supplier_id.required' => 'Choose the supplier.',
            'bill_date.before_or_equal' => "The bill date can't be in the future.",
            'paid_amount.lte' => "Paid now can't be more than the bill total. Enter extra money as a payment on the supplier's page.",
            'items.required' => 'Add at least one medicine.',
            'items.*.universal_product_id.required' => 'Choose a medicine.',
            'items.*.expiry_date.after' => 'This was already expired on the bill date.',
        ];
    }

    public function attributes(): array
    {
        return [
            'net_amount' => 'bill total',
            'items.*.batch_no' => 'batch number',
            'items.*.expiry_date' => 'expiry date',
            'items.*.quantity' => 'quantity',
            'items.*.free_quantity' => 'free quantity',
            'items.*.rate' => 'rate',
            'items.*.discount' => 'discount',
            'items.*.gst_rate' => 'GST',
            'items.*.mrp' => 'MRP',
            'items.*.selling_price' => 'selling rate',
        ];
    }
}
