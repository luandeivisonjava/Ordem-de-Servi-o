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
 @if($errors->any())<x-alerts.alert variant="danger">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</x-alerts.alert>@endif
 <x-dashboard.overview :metrics="$metrics" :orders="$orders" :activities="$activities" :cash="$cash" />
@endsection
