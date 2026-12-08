<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordEmailRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

class PasswordController extends Controller
{
    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(PasswordEmailRequest $request)
    {
        if (in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['log', 'array', null], true)) {
            return back()->withErrors(['email' => 'A recuperação de senha ainda não está disponível. Entre em contato com a empresa.']);
        }

        try {
            Password::sendResetLink($request->safe()->only('email'));
        } catch (Throwable $exception) {
            // Do not log transport exceptions: some may contain credentials or tokens.
            return back()->withErrors(['email' => 'Não foi possível enviar a solicitação. Tente novamente mais tarde.']);
        }

        // Do not disclose whether the address exists or whether a token was throttled.
        return back()->with('status', 'Se houver uma conta com este e-mail, você receberá um link para redefinir sua senha.');
    }

    public function edit(string $token)
    {
        return view('auth.reset-password', ['token' => $token]);
    }

    public function update(ResetPasswordRequest $request)
    {
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'password_confirmation', 'token']),
            function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
                // Revoke persisted sessions in the database session driver after password reset.
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))
                        ->table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                }
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PasswordReset) {
            return back()->withErrors(['email' => 'O link de redefinição é inválido ou expirou. Solicite um novo link.'])->withInput($request->only('email'));
        }

        return redirect()->route('login')->with('status', 'Senha redefinida com sucesso. Entre com sua nova senha.');
    }
}
