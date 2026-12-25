<?php

namespace App\Http\Requests;

use App\Models\Shop;
use App\Rules\BillNote;
use App\Rules\BillPrefix;
use App\Support\Gst;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShopRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
       return [
            'name' => [
            'required',
            'string',
            'max:255',         
            ],
            'shop_email' => ['nullable', 'email', 'max:255'],
            'shop_phone_number' => ['nullable', 'string', 'max:20'],
            'gst_number' => ['nullable', 'string', 'regex:'.Gst::GSTIN_REGEX],
            'bill_prefix' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z0-9]{1,3}$/', new BillPrefix($this->route('shop'))],
            'bill_note' => ['nullable', 'string', new BillNote],
            'pan_number' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'integer', 'in:1,2'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'registration_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,png,jpeg', 'max:2048'],
            'reg_upi_id' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'image', 'mimes:jpg,png,jpeg', 'max:2048'],
            'wholesale_margin' => [Rule::requiredIf($this->has('wholesale_margin')), 'nullable', 'numeric', 'min:0', 'max:90'],
            'wholesale_pricing' => ['nullable', 'string', Rule::in([
                ...Shop::WHOLESALE_PRICING,
                // Only once a formula has been picked on the Pricing formulas page.
                ...($this->route('shop')?->formula()->exists() ? [Shop::PRICING_CUSTOM_FORMULA] : []),
            ])],
            'wholesale_markup' => [
                Rule::requiredIf($this->has('wholesale_markup') && $this->input('wholesale_pricing') === Shop::PRICING_COST_PLUS_MARKUP),
                'nullable', 'numeric', 'min:0', 'max:500',
            ],
            'pincode' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'integer'],
            'state' => ['nullable', 'integer'],
            'country' => ['nullable', 'integer'],
            'landmark' => ['nullable', 'string', 'max:255'],
            'street_number' => ['nullable', 'string', 'max:50'],
            'street_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->bill_note)) {
            $this->merge(['bill_note' => BillNote::clean($this->bill_note) ?: null]);
        }
        if (is_string($this->bill_prefix)) {
            $this->merge(['bill_prefix' => strtoupper(trim($this->bill_prefix))]);
        }
        if ($this->has('gst_number')) {
            $this->merge(['gst_number' => Gst::normalizeGstin($this->gst_number)]);
        }
    }

    public function messages(): array
    {
        return [
            'gst_number.regex' => Gst::GSTIN_MESSAGE,
            'bill_prefix.regex' => 'Use 1 to 3 letters or digits, without spaces or signs.',
        ];
    }
}
