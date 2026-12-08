@extends('layouts.public')
@php($title = 'Redefinir senha | Controle de Serviços')
@section('content')
 <div class="mx-auto max-w-md py-8">
  <x-cards.card title="Defina sua nova senha">
   <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    @error('token')<x-alerts.alert variant="danger">{{ $message }}</x-alerts.alert>@enderror
    <x-auth.input-field id="reset-email" name="email" label="E-mail" type="email" autocomplete="email" :value="old('email', request('email'))" />
    <x-auth.input-field id="reset-password" name="password" label="Nova senha" type="password" autocomplete="new-password" minlength="12" maxlength="72" :hint="\App\Support\PasswordPolicy::DESCRIPTION" />
    <x-auth.input-field id="reset-password-confirmation" name="password_confirmation" label="Confirmar nova senha" type="password" autocomplete="new-password" minlength="12" maxlength="72" />
    <x-buttons.button type="submit" class="w-full">Redefinir senha</x-buttons.button>
   </form>
  </x-cards.card>
  <a href="{{ route('password.request') }}" class="mt-5 block text-center text-sm text-blue-300">Solicitar um novo link</a>
 </div>
@endsection
