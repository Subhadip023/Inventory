<?php

namespace App\Http\Requests;

use App\Support\ShopPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A shop's role, new or changed. Access is checked in StaffRoleController. */
class StaffRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')
                ->where('shop_id', (int) session()->get('current_shop'))->ignore($this->route('role'))],
            'permissions' => 'nullable|array',
            'permissions.*' => ['string', Rule::in(array_keys(ShopPermissions::ALL))],
        ];
    }

    public function messages(): array
    {
        return ['name.unique' => 'You already have a role with this name.'];
    }
}
