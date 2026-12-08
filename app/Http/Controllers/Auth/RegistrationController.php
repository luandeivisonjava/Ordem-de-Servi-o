<?php

namespace App\Http\Controllers\Auth;

use App\Enums\CustomerType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function create()
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request)
    {
        try {
            $user = DB::transaction(function () use ($request) {
                $user = new User($request->safe()->only(['name', 'email', 'document', 'phone']));
                $user->password = Hash::make($request->validated('password'));
                $user->role = UserRole::Customer;
                $user->save();
                $customer = new Customer($request->safe()->only(['name', 'email', 'document', 'phone']));
                $customer->type = CustomerType::fromDocument($request->validated('document'));
                $customer->user()->associate($user);
                $customer->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['document' => 'Já existe um cadastro com estes dados. Entre em contato com a empresa.'])->errorBag('register');
        }

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('url.intended');

        return redirect()->route('portal.dashboard')->with('status', 'Cadastro realizado com sucesso. Bem-vindo ao portal!');
    }
}
