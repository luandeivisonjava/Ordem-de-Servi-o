<?php

namespace App\Http\Requests\Auth;

use App\Support\PasswordPolicy;

class ResetPasswordRequest extends PasswordEmailRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'token' => ['required', 'string', 'max:255'], 'password' => PasswordPolicy::rules(), 'password_confirmation' => ['required', 'string']];
    }
}
