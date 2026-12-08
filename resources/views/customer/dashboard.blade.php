@extends('layouts.customer')
@php
 $title = 'Portal do cliente | Controle de Serviços';
 $userName = $user->name;
 $navigation = [['label' => 'Meus atendimentos', 'href' => route('portal.dashboard'), 'active' => true]];
@endphp
@section('profile-menu')
 <p class="mb-3 px-2 text-sm text-muted">Cliente</p>
 <x-auth.logout-form />
@endsection
@section('content')
 <x-auth.feedback />
 <h1 class="text-2xl font-semibold">Bem-vindo, {{ $user->name }}.</h1>
 <p class="mb-8 mt-2 text-muted">Este é o seu espaço para acompanhar as ordens de serviço.</p>
 <x-cards.card title="Suas ordens de serviço">
  <div class="rounded-xl border border-dashed border-secondary px-5 py-12 text-center">
   <h2 class="font-semibold">Ainda não existem ordens cadastradas.</h2>
   <p class="mt-3 text-sm leading-6 text-muted">Quando os atendimentos estiverem disponíveis, você poderá acompanhar aqui as informações dos seus serviços.</p>
  </div>
 </x-cards.card>
@endsection
