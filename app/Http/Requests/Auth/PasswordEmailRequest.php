<?php

namespace App\Http\Requests\Auth;

class PasswordEmailRequest extends AuthRequest
{
    protected function prepareForValidation(): void
    {
        $this->normalizeEmail();
    }

    public function rules(): array
    {
        return ['email' => ['required', 'string', 'email', 'max:255']];
    }
}
