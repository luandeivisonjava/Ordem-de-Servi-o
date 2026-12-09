@extends('layouts.customer')
@php
 $title = 'Portal do cliente | Controle de Serviços';
 $userName = $user->name;
 $navigation = [['label' => 'Visão geral', 'href' => route('portal.dashboard'), 'active' => true], ['label' => 'Minhas ordens', 'href' => route('portal.service-orders.index'), 'active' => false]];
@endphp
@section('profile-menu')
 <p class="mb-3 px-2 text-sm text-muted">Cliente</p>
 <x-auth.logout-form />
@endsection
@section('content')
 <x-auth.feedback />
 <h1 class="text-2xl font-semibold">Bem-vindo, {{ $user->name }}.</h1>
 <p class="mb-8 mt-2 text-muted">Este é o seu espaço para acompanhar as ordens de serviço.</p>
 <x-dashboard.overview :metrics="$metrics" :orders="$orders" :activities="$activities" :cash="$cash" portal />
@endsection
