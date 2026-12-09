<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordEmailRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\Auth\PasswordResetMailer;
use App\Services\Auth\PasswordResetRequests;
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

    public function email(PasswordEmailRequest $request, PasswordResetMailer $mailer, PasswordResetRequests $resets)
    {
        try {
            $mailer->prepare();
        } catch (Throwable) {
            return back()->withErrors(['email' => 'A recuperação de senha ainda não está disponível. Entre em contato com a empresa.']);
        }

        try {
            // Retain the broker's minimum timebox for unknown/ineligible addresses as well.
            Password::broker()->getTimebox()->call(function () use ($request, $resets) {
                $user = User::where('email', strtolower($request->string('email')->toString()))->first();
                if ($user?->canAccessSystem()) {
                    $resets->request($user, null, 'Solicitação recebida pelo formulário público de recuperação.');
                }
            }, 200000);
        } catch (Throwable $exception) {
            // The same external response covers unknown users and per-user delivery/audit failures.
        }

        // Do not disclose whether the address exists or whether a token was throttled.
        return back()->with('status', 'Solicitação recebida. Se houver uma conta apta e o envio puder ser concluído, você receberá um link para redefinir sua senha.');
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
