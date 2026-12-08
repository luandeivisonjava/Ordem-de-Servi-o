@extends('layouts.public')
@php($title = 'Entrar | Controle de Serviços')
@section('content')
 <div class="mx-auto max-w-md py-8">
  <x-auth.feedback />
  <x-cards.card title="Entre na sua conta" description="Acesse sua área com e-mail e senha.">
   <x-auth.login-form />
  </x-cards.card>
  <a href="{{ route('home') }}" class="mt-5 block text-center text-sm text-blue-300">Voltar ao início</a>
 </div>
@endsection
