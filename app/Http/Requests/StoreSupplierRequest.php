<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Support\Gst;
use Illuminate\Foundation\Http\FormRequest;

/** Used for both create and update. Access is checked in SupplierController. */
class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => $this->filled('phone') ? preg_replace('/[\s-]/', '', (string) $this->phone) : null,
            'gst_number' => Gst::normalizeGstin($this->gst_number),
            'dl_number' => $this->filled('dl_number') ? strtoupper(trim((string) $this->dl_number)) : null,
        ]);
    }

    public function rules(): array
    {
        $wholesale = Shop::whereKey((int) session()->get('current_shop'))->where('type', Shop::TYPE_WHOLESALE)->exists();

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'address' => ['nullable', 'string', 'max:1000'],
            'gst_number' => ['nullable', 'string', 'regex:'.Gst::GSTIN_REGEX],
            'dl_number' => [$wholesale ? 'required' : 'nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number (7–15 digits, optional leading +).',
            'dl_number.required' => "Enter the supplier's drug licence number. It is printed on their bill.",
            'gst_number.regex' => Gst::GSTIN_MESSAGE,
        ];
    }
}
