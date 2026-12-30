<?php

namespace App\Http\Requests;

use App\Models\Account;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CustomerProfileUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() ?? false;
    }

    /**
     * Normalize username before validation so it matches the login lookup.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('username') && $this->has('email')) {
            $this->merge([
                'username' => Str::lower(trim((string) $this->input('username'))),
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique(Account::class, 'username')->ignore($this->user()->account_id, 'account_id'),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(Account::class)->ignore($this->user()->account_id, 'account_id'),
            ],
            'no_hp' => [
                'required',
                'string',
                'max:15',
                Rule::unique(Account::class, 'no_hp')->ignore($this->user()->account_id, 'account_id'),
            ],
            'password' => ['nullable', 'string', Password::defaults(), 'confirmed'],
            'photo_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'hapus_foto_profil' => ['nullable', 'boolean'],
        ];
    }
}
