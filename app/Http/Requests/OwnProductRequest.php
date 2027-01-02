<?php

namespace App\Http\Requests;

use App\Models\Manufacturer;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/** A shop owner's own product: the catalogue's rules, without what only a super admin decides. */
class OwnProductRequest extends StoreUniversalProductRequest
{
    public function authorize(): bool
    {
        return $this->user()->ownsShop((int) session()->get('current_shop'));
    }

    public function rules(): array
    {
        return [
            // Same length as an HSN in the catalogue import. Spaces are allowed: 3004 90 99.
            'hsn_code' => ['nullable', 'string', 'max:20', 'regex:/^\s*(\d\s*){4,8}$/'],
            'medicine_category_id' => 'required|exists:medicine_categories,id',
        ] + Arr::except(parent::rules(), ['verified', 'description']);
    }

    public function messages(): array
    {
        return [
            'hsn_code.regex' => 'HSN should be 4 to 8 digits.',
            'medicine_category_id.required' => 'Choose the category.',
        ] + parent::messages();
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $m = $validator->errors()->has('manufacturer') ? null : Manufacturer::findByName($this->input('manufacturer'));
            if ($m && ! $m->is_active) {
                $validator->errors()->add('manufacturer', "{$m->name} products are no longer available.");
            }
        }];
    }
}
