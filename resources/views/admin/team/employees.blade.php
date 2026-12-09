@extends('admin.team.layout')
@section('team-content')
<div class="mb-6 flex flex-wrap justify-between gap-4"><h2 class="text-xl font-semibold">Funcionários</h2>
@can('manage',\App\Models\Employee::class)<x-buttons.button :href="route('admin.team.employees.create')">Cadastrar funcionário</x-buttons.button>
@endcan</div>
<form method="GET" class="mb-6 grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-5"><x-service-orders.input name="search" label="Nome, e-mail ou código" :value="$filters['search'] ?? ''" maxlength="100" /><x-forms.select-field name="role" label="Perfil" :value="$filters['role'] ?? ''" :options="[''=>'Todos']+collect(\App\Enums\UserRole::cases())->reject(fn($r)=>$r===\App\Enums\UserRole::Customer)->mapWithKeys(fn($r)=>[$r->value=>$r->label()])->all()" /><x-forms.select-field name="status" label="Cadastro profissional" :value="$filters['status'] ?? ''" :options="[''=>'Todos','active'=>'Ativo','inactive'=>'Inativo','suspended'=>'Suspenso']" /><x-forms.select-field name="sort" label="Ordenação" :value="$filters['sort'] ?? 'newest'" :options="['newest'=>'Recentes','oldest'=>'Antigos','name'=>'Código']" /><x-buttons.button type="submit">Filtrar</x-buttons.button></form>
<x-tables.table caption="Funcionários"><x-slot:head><tr><th>Nome / código</th><th>Perfil</th><th>Cargo / setor</th><th>Cadastro</th><th>Conta</th></tr></x-slot:head>
@forelse($employees as $employee)
<tr><td><a class="text-blue-300" href="{{ route('admin.team.employees.show',$employee) }}">{{ $employee->user->name }}</a><p class="mt-1 text-xs text-muted">{{ $employee->employee_code }}</p></td><td>{{ $employee->user->role->label() }}</td><td>{{ $employee->job_title ?: 'Não informado' }}<p class="text-xs text-muted">{{ $employee->department }}</p></td><td>{{ ['active'=>'Ativo','inactive'=>'Inativo','suspended'=>'Suspenso'][$employee->status] }}</td><td>{{ $employee->user->is_active?'Ativa':'Inativa' }}</td></tr>
@empty
<tr><td colspan="5" class="text-muted">Nenhum funcionário encontrado.</td></tr>
@endforelse
</x-tables.table><div class="mt-4">{{ $employees->links('components.navigation.pagination') }}</div>
@endsection
