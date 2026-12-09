<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($current = $request->user()) {
            $user = User::with('employee')->find($current->id);
            if ($user?->canAccessSystem() && ! $request->session()->has('access_version') && Auth::guard()->viaRemember()) {
                $request->session()->put('access_version', $user->access_version);
            }
            if (! $user || ! $user->canAccessSystem() || (int) $request->session()->get('access_version', 1) !== $user->access_version) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return $request->expectsJson() ? response()->json(['message' => 'Sua sessão foi encerrada. Entre novamente com uma conta ativa.'], 401) : redirect()->route('login')->withErrors(['email' => 'Sua sessão foi encerrada. Entre novamente com uma conta ativa.']);
            }
            Auth::guard()->setUser($user);
        }

        return $next($request);
    }
}
