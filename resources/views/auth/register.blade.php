@extends('layouts.public')
@php($title = 'Cadastro de cliente | Controle de Serviços')
@section('content')
 <div class="mx-auto max-w-lg py-8">
  <x-cards.card title="Crie sua conta de cliente" description="Cadastro público exclusivo para clientes.">
   <x-auth.register-form />
  </x-cards.card>
  <a href="{{ route('home') }}" class="mt-5 block text-center text-sm text-blue-300">Voltar ao início</a>
 </div>
@endsection
