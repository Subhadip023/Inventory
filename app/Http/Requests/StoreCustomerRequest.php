<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Support\Gst;
use App\Support\GstState;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Used for both create and update; on update the current customer is
 * excluded from the per-shop phone uniqueness check.
 */
class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authorization is done in the controller via CustomerPolicy.
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => $this->filled('phone') ? preg_replace('/[\s-]/', '', (string) $this->phone) : null,
            'gst_number' => Gst::normalizeGstin($this->gst_number),
            'dl_number' => $this->filled('dl_number') ? strtoupper(trim((string) $this->dl_number)) : null,
            'credit_limit' => $this->creditLimit(),
        ]);
    }

    /** Someone who can't approve credit can't raise a limit either: it stays as it is. */
    private function creditLimit(): mixed
    {
        if (! $this->user()->canOverrideCredit((int) session()->get('current_shop'))) {
            return $this->route('customer')?->credit_limit ?? 0;
        }

        return $this->filled('credit_limit') ? $this->credit_limit : 0;
    }

    public function rules(): array
    {
        $shopId = (int) session()->get('current_shop');
        $customer = $this->route('customer');
        // Wholesalers may only supply licensed buyers.
        $wholesale = (bool) Shop::whereKey($shopId)->where('type', Shop::TYPE_WHOLESALE)->exists();

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/',
                Rule::unique('customers', 'phone')
                    ->where('shop_id', $shopId)
                    ->ignore($customer?->id),
            ],
            'address' => ['nullable', 'string', 'max:1000'],
            'state_code' => ['nullable', 'string', Rule::in(array_keys(GstState::all()))],
            'gst_number' => ['nullable', 'string', 'regex:'.Gst::GSTIN_REGEX],
            'dl_number' => [$wholesale ? 'required' : 'nullable', 'string', 'max:50'],
            'credit_limit' => ['numeric', 'min:0', 'max:9999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number (7–15 digits, optional leading +).',
            'phone.unique' => 'Another customer in this shop already has this phone number.',
            'dl_number.required' => 'Wholesale buyers need a drug licence number.',
            'gst_number.regex' => Gst::GSTIN_MESSAGE,
        ];
    }
}
