@extends('layouts.admin')
@php
 $title = 'Painel administrativo | Controle de Serviços';
 $userName = $user->name;
@endphp
@section('profile-menu')
 <p class="mb-3 px-2 text-sm text-muted">{{ $user->role->label() }}</p>
 <x-auth.logout-form />
@endsection
@section('content')
 <x-auth.feedback />
 <div class="mb-8 flex flex-wrap items-start justify-between gap-4">
  <div><h1 class="text-2xl font-semibold">Bem-vindo, {{ $user->name }}.</h1><p class="mt-2 text-muted">Seu ponto de partida para organizar a operação.</p></div>
  <x-badges.badge>{{ $user->role->label() }}</x-badges.badge>
 </div>
 <x-alerts.alert class="mb-6">Os cards abaixo são ilustrativos, sem indicadores integrados.</x-alerts.alert>
 @can('viewAny', \App\Models\Customer::class)
 <div class="mb-6"><x-buttons.button :href="route('admin.customers.index')">Gerenciar clientes</x-buttons.button></div>
 @endcan
 <div class="grid gap-5 md:grid-cols-3">
  @foreach(['Atendimentos', 'Equipe', 'Visão gerencial'] as $cardTitle)
   <x-cards.card :title="$cardTitle" description="Área preparada para uma próxima etapa."><p class="text-sm text-muted">Sem dados integrados.</p></x-cards.card>
  @endforeach
 </div>
@endsection
