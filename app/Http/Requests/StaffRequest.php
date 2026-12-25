<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Add a worker (a new login, or user_id for one made earlier), or change one. Access is checked in StaffController. */
class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $shopId = (int) session()->get('current_shop');
        $rules = ['role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('shop_id', $shopId)]];

        if ($this->route('user')) {
            return $rules + ['password' => 'nullable|string|min:8|max:72'];
        }
        if ($this->filled('user_id')) {
            return $rules + ['user_id' => ['integer',
                // A closure: the rule's own where() would turn false into ''.
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('added_by', $this->user()->id)->where('is_super_admin', false)->whereNull('deleted_at')),
                Rule::unique('shop_user', 'user_id')->where('shop_id', $shopId)]];
        }

        return $rules + [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone_number' => 'nullable|string|max:15|unique:users,phone_number',
            'password' => 'required|string|min:8|max:72',
        ];
    }

    public function messages(): array
    {
        return [
            'role_id.required' => 'Choose a role.',
            'email.unique' => 'This email already has a login. Use another email.',
            'user_id.unique' => 'They already work in this shop.',
        ];
    }
}
