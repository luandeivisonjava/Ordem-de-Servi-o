<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $key = 'login:'.hash('sha256', Str::lower($request->string('email')->toString()).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout($request));
            throw ValidationException::withMessages(['email' => 'Muitas tentativas. Tente novamente em '.RateLimiter::availableIn($key).' segundos.'])->errorBag('login');
        }

        if (! Auth::attemptWhen($request->safe()->only(['email', 'password']), fn ($user) => $user->canAccessSystem(), $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'E-mail ou senha inválidos.'])->errorBag('login');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        // Always choose a profile-compatible destination; never trust url.intended.
        $request->session()->forget('url.intended');
        $request->session()->put('access_version', $request->user()->access_version);

        return redirect()->route($request->user()->role->dashboardRoute());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Você saiu da sua conta com segurança.');
    }
}
