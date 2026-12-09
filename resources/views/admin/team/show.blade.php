@extends('admin.team.layout')
@section('team-content')
<div class="mb-6 flex flex-wrap justify-between gap-4"><div><h2 class="text-2xl font-semibold">{{ $employee->user->name }}</h2><p class="mt-2 text-muted">{{ $employee->employee_code }} · {{ $employee->user->role->label() }}</p></div>
@can('manage',\App\Models\Employee::class)<x-buttons.button :href="route('admin.team.users.edit',$employee->user)">Editar cadastro e acesso</x-buttons.button>
@endcan</div>
<x-cards.card title="Dados profissionais"><dl class="grid gap-5 sm:grid-cols-2"><x-admin.customers.detail label="Cargo" :value="$employee->job_title" /><x-admin.customers.detail label="Departamento" :value="$employee->department" /><x-admin.customers.detail label="Situação profissional" :value="['active'=>'Ativo','inactive'=>'Inativo','suspended'=>'Suspenso'][$employee->status]" /><x-admin.customers.detail label="Conta de acesso" :value="$employee->user->is_active?'Ativa':'Inativa'" />
@can('manage',\App\Models\Employee::class)<x-admin.customers.detail label="E-mail" :value="$employee->user->email" /><x-admin.customers.detail label="Telefone" :value="$employee->user->phone" /><x-admin.customers.detail label="Celular profissional" :value="$employee->mobile" /><x-admin.customers.detail label="Ingresso" :value="$employee->hire_date?->format('d/m/Y')" /><x-admin.customers.detail label="Observações internas" :value="$employee->notes" />
@endcan</dl></x-cards.card>
@if($employee->technicianProfile)<div class="mt-6"><x-cards.card title="Perfil técnico"><p class="text-sm">{{ $employee->technicianProfile->specialties->pluck('name')->join(', ') ?: 'Especialidades não informadas.' }}</p><p class="mt-3 text-sm text-muted">{{ $employee->technicianProfile->is_available?'Disponível':'Indisponível' }} · Capacidade de referência: {{ $employee->technicianProfile->service_capacity ?? 'Não configurada' }}</p><p class="mt-3 whitespace-pre-wrap text-sm text-muted">{{ $employee->technicianProfile->technical_description }}</p></x-cards.card></div>
@endif
<div class="mt-6"><x-cards.card title="OS ativas sob responsabilidade"><div class="space-y-3">
@forelse($orders as $order)<a class="block rounded-lg border border-secondary p-3 text-blue-300" href="{{ route('admin.service-orders.show',$order) }}">{{ $order->order_number }} · {{ $order->equipment->name }}</a>
@empty<p class="text-sm text-muted">Nenhuma OS ativa atribuída.</p>
@endforelse</div><div class="mt-4">{{ $orders->links('components.navigation.pagination') }}</div></x-cards.card></div>
@can('manage',\App\Models\Employee::class)<div class="mt-6 grid items-start gap-6 lg:grid-cols-2"><x-cards.card title="Acesso e senha"><a class="text-sm text-blue-300" href="{{ route('admin.team.users.show',$employee->user) }}">Consultar conta de acesso</a><form method="POST" action="{{ route('admin.team.users.reset',$employee->user) }}" class="mt-5 space-y-4">
@csrf<x-service-orders.input name="reason" label="Motivo da redefinição de senha" required maxlength="5000" /><x-finance.confirmation /><x-buttons.button type="submit" variant="secondary">Enviar link seguro de redefinição</x-buttons.button></form></x-cards.card><x-cards.card title="Histórico do cadastro">
@include('components.team.history')</x-cards.card></div>
@endcan
@endsection
