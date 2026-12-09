@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />
@endsection
@section('content')
<x-auth.feedback />
<div class="mb-8"><p class="text-sm text-blue-300">Operação e pessoas</p><h1 class="mt-2 text-3xl font-semibold">Gestão da equipe</h1><p class="mt-2 text-sm text-muted">Cadastros profissionais, disponibilidade e distribuição de atendimentos.</p></div>
<nav class="mb-6 flex flex-wrap gap-2 text-sm" aria-label="Equipe">
@can('dashboard',\App\Models\Employee::class)<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300" href="{{ route('admin.team.index') }}">Visão geral</a>
@endcan
@foreach(['employees.index'=>'Funcionários','workload'=>'Carga de trabalho','specialties'=>'Especialidades','assignments'=>'Atribuições'] as $route=>$label)
<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300" href="{{ route('admin.team.'.$route) }}">{{ $label }}</a>
@endforeach
@can('manage',\App\Models\Employee::class)<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300" href="{{ route('admin.team.users.index') }}">Usuários</a>
@endcan
</nav>
@if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger"><ul class="list-inside list-disc text-sm">
@foreach($errors->all() as $error)<li>{{ $error }}</li>
@endforeach</ul></x-alerts.alert></div>
@endif
@yield('team-content')
@endsection
