@extends('admin.team.layout')
@section('team-content')
@can('manage',\App\Models\Employee::class)<x-cards.card title="Cadastrar especialidade"><form method="POST" action="{{ route('admin.team.specialties.store') }}" class="grid items-end gap-4 sm:grid-cols-3">
@csrf<x-service-orders.input name="name" label="Nome" required maxlength="150" /><x-service-orders.input name="description" label="Descrição" maxlength="5000" /><input type="hidden" name="is_active" value="1"><x-buttons.button type="submit">Cadastrar especialidade</x-buttons.button></form></x-cards.card>
@endcan
<div class="mt-6 space-y-4">
@forelse($specialties as $specialty)<x-cards.card :title="$specialty->name"><p class="text-sm text-muted">{{ $specialty->is_active?'Ativa':'Inativa' }} · {{ $specialty->technicians_count }} vínculo(s)</p><p class="mt-2 text-sm text-muted">{{ $specialty->description }}</p>
@can('manage',\App\Models\Employee::class)<details class="mt-4"><summary class="cursor-pointer text-sm text-blue-300">Editar especialidade</summary><form method="POST" action="{{ route('admin.team.specialties.update',$specialty) }}" class="mt-4 grid items-end gap-4 sm:grid-cols-2">
@csrf @method('PUT')<x-service-orders.input name="name" label="Nome" :value="$specialty->name" required maxlength="150" /><x-forms.select-field name="is_active" label="Situação" :value="$specialty->is_active?1:0" :options="['1'=>'Ativa','0'=>'Inativa']" /><x-service-orders.input name="description" label="Descrição" :value="$specialty->description" maxlength="5000" /><x-buttons.button type="submit" variant="secondary">Salvar especialidade</x-buttons.button></form></details>
@endcan</x-cards.card>
@empty<p class="text-sm text-muted">Nenhuma especialidade cadastrada. Configure as áreas reais atendidas pela equipe.</p>
@endforelse
</div><div class="mt-4">{{ $specialties->links('components.navigation.pagination') }}</div>
@endsection
