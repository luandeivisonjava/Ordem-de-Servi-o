@extends('layouts.public')
@php($title = 'Recuperar senha | Controle de Serviços')
@section('content')
 <div class="mx-auto max-w-md py-8">
  <x-auth.feedback />
  <x-cards.card title="Esqueceu sua senha?" description="Informe seu e-mail para solicitar um link de redefinição.">
   <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
    @csrf
    <x-auth.input-field id="recovery-email" name="email" label="E-mail" type="email" autocomplete="email" maxlength="255" />
    <x-buttons.button type="submit" class="w-full">Enviar link de recuperação</x-buttons.button>
   </form>
  </x-cards.card>
  <a href="{{ route('login') }}" class="mt-5 block text-center text-sm text-blue-300">Voltar ao login</a>
 </div>
@endsection
