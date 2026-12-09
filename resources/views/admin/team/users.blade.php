@extends('admin.team.layout')
@section('team-content')
<h2 class="mb-6 text-xl font-semibold">Contas de acesso</h2><form method="GET" class="mb-6 grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-5"><x-service-orders.input name="search" label="Nome ou e-mail" :value="$filters['search'] ?? ''" maxlength="100" /><x-forms.select-field name="role" label="Perfil" :value="$filters['role'] ?? ''" :options="[''=>'Todos']+collect(\App\Enums\UserRole::cases())->mapWithKeys(fn($r)=>[$r->value=>$r->label()])->all()" /><x-forms.select-field name="is_active" label="Conta" :value="$filters['is_active'] ?? ''" :options="[''=>'Todas','1'=>'Ativa','0'=>'Inativa']" /><x-forms.select-field name="sort" label="Ordenação" :value="$filters['sort'] ?? 'name'" :options="['name'=>'Nome','newest'=>'Recentes','oldest'=>'Antigas']" /><x-buttons.button type="submit">Filtrar</x-buttons.button></form>
<x-tables.table caption="Usuários"><x-slot:head><tr><th>Usuário</th><th>E-mail</th><th>Perfil</th><th>Conta</th></tr></x-slot:head>
@forelse($users as $record)<tr><td><a class="text-blue-300" href="{{ route('admin.team.users.show',$record) }}">{{ $record->name }}</a></td><td>{{ $record->email }}</td><td>{{ $record->role->label() }}</td><td>{{ $record->is_active?'Ativa':'Inativa' }}</td></tr>
@empty<tr><td colspan="4" class="text-muted">Nenhum usuário encontrado.</td></tr>
@endforelse
</x-tables.table><div class="mt-4">{{ $users->links('components.navigation.pagination') }}</div>
@endsection
