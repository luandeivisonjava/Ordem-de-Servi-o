@extends('admin.team.layout')
@section('team-content')
<x-cards.card title="Conta de acesso"><h2 class="text-xl font-semibold">{{ $record->name }}</h2><p class="mt-3 text-muted">{{ $record->email }} · {{ $record->role->label() }} · {{ $record->is_active?'Ativa':'Inativa' }}</p>
@if($record->role->value==='customer')<p class="mt-4 text-sm text-muted">Conta de cliente vinculada ao fluxo público. Conversão e edição de perfil indisponíveis neste módulo.</p>
@else<div class="mt-5 flex flex-wrap gap-3"><x-buttons.button :href="route('admin.team.users.edit',$record)">Editar conta e cadastro</x-buttons.button>
@if($record->employee)<x-buttons.button variant="secondary" :href="route('admin.team.employees.show',$record->employee)">Cadastro profissional</x-buttons.button>
@endif</div>
@endif</x-cards.card><div class="mt-6"><x-cards.card title="Histórico de alterações">
@include('components.team.history')</x-cards.card></div>
@endsection
