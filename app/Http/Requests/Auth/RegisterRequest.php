<?php

namespace App\Http\Requests\Auth;

use App\Rules\BrazilianDocument;
use App\Support\CustomerData;
use App\Support\PasswordPolicy;
use Illuminate\Validation\Rule;

class RegisterRequest extends AuthRequest
{
    protected $errorBag = 'register';

    protected function prepareForValidation(): void
    {
        $this->merge(CustomerData::normalize($this->all()));
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'document' => ['bail', 'required', 'string', new BrazilianDocument, Rule::unique('users', 'document'), Rule::unique('customers', 'document')],
            'phone' => CustomerData::phoneRules(true),
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email'), Rule::unique('customers', 'email')],
            'password' => PasswordPolicy::rules(),
            'password_confirmation' => ['required', 'string'],
        ];
    }
}
