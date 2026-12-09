@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />
@endsection
@section('content')
<x-auth.feedback />
<div class="mb-8"><p class="text-sm text-blue-300">Controle de Serviços</p><h1 class="mt-2 text-3xl font-semibold">Gestão financeira</h1><p class="mt-2 text-sm text-muted">Contas, pagamentos e caixa com histórico preservado.</p></div>
@can('viewAny',\App\Models\FinancialAccount::class)
<nav aria-label="Financeiro" class="mb-6 flex flex-wrap gap-2 text-sm">
@foreach(['index'=>'Visão geral','accounts.index'=>'Contas','cash'=>'Fluxo de caixa','categories'=>'Categorias','history'=>'Histórico'] as $route=>$label)<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300 hover:bg-secondary" href="{{ route('admin.finance.'.$route) }}">{{ $label }}</a>
@endforeach</nav>
@endcan
@if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger"><ul class="list-inside list-disc text-sm">
@foreach($errors->all() as $error)<li>{{ $error }}</li>
@endforeach</ul></x-alerts.alert></div>
@endif
@yield('finance-content')
<p class="mt-8 text-xs text-muted">Valores em reais. Datas e horários no fuso {{ config('app.timezone') }}.</p>
@endsection
