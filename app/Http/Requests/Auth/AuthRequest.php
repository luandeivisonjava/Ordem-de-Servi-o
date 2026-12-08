<?php

namespace App\Http\Requests\Auth;

use App\Support\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;

abstract class AuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function messages(): array
    {
        return [
            'required' => 'O campo :attribute é obrigatório.',
            'string' => 'Informe um valor válido para :attribute.',
            'email' => 'Informe um e-mail válido.',
            'max' => 'O campo :attribute deve ter no máximo :max caracteres.',
            'min' => 'O campo :attribute deve ter no mínimo :min caracteres.',
            'confirmed' => 'A confirmação da senha não confere.',
            'password.regex' => PasswordPolicy::DESCRIPTION,
            'phone.regex' => 'Informe um telefone com DDD válido, com 10 ou 11 dígitos.',
            'document.unique' => 'Este CPF ou CNPJ já está cadastrado.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'remember.boolean' => 'A opção lembrar acesso é inválida.',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'nome completo', 'document' => 'CPF ou CNPJ', 'phone' => 'telefone', 'email' => 'e-mail', 'password' => 'senha', 'password_confirmation' => 'confirmação da senha', 'token' => 'token'];
    }

    protected function normalizeEmail(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
