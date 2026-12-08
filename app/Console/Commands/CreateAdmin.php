<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Cria um administrador sem credenciais padrão.';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Este comando exige entrada interativa.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Nome completo'),
            'email' => mb_strtolower(trim((string) $this->ask('E-mail'))),
            'password' => $this->secret('Senha (mínimo 12 caracteres, máximo 72 bytes, maiúsculas, minúsculas, números e símbolos)', false),
            'password_confirmation' => $this->secret('Confirme a senha', false),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => PasswordPolicy::rules(),
        ]);

        if ($validator->fails()) {
            $this->error('Dados inválidos. Verifique nome, e-mail único e confirmação da senha. '.PasswordPolicy::DESCRIPTION);

            return self::FAILURE;
        }

        $user = new User(['name' => $data['name'], 'email' => $data['email']]);
        $user->password = Hash::make($data['password']);
        $user->role = UserRole::Admin;
        $user->save();

        $this->info('Administrador criado com sucesso.');

        return self::SUCCESS;
    }
}
