@extends('layouts.public')
@section('content')
 <div class="mx-auto max-w-lg py-16">
  <x-cards.card title="Acesso não autorizado" description="Seu perfil não tem permissão para acessar esta área.">
   <x-buttons.button :href="auth()->check() ? route(auth()->user()->role->dashboardRoute()) : route('login')">Voltar à minha área</x-buttons.button>
  </x-cards.card>
 </div>
@endsection
