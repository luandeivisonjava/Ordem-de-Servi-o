<?php

namespace App\Http\Requests\Auth;

class LoginRequest extends AuthRequest
{
    protected $errorBag = 'login';

    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
    }

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255'], 'password' => ['required', 'string', 'max:128'], 'remember' => ['sometimes', 'boolean']];
    }
}
