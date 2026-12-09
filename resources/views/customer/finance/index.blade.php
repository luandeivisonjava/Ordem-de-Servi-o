@extends('customer.service-orders.layout')
@php($title='Meu financeiro | Controle de Serviços')
@section('order-content')
<h1 class="mb-6 text-3xl font-semibold">Meu financeiro</h1><form method="GET" class="mb-6 flex flex-wrap items-end gap-3"><x-service-orders.input name="search" label="Descrição" :value="request('search')" maxlength="100" /><x-forms.select-field name="status" label="Situação" :value="request('status')" :options="[''=>'Todas','pending'=>'Pendente','partially_paid'=>'Parcial','paid'=>'Quitada','overdue'=>'Vencida','cancelled'=>'Cancelada']" /><x-buttons.button type="submit">Filtrar</x-buttons.button></form>
<div class="space-y-4">@forelse($accounts as $account)<x-cards.card><a class="break-words font-semibold text-blue-300" href="{{ route('portal.finance.show',$account) }}">{{ $account->description }}</a><div class="mt-4"><x-finance.balance :account="$account" /></div></x-cards.card>@empty<p class="text-muted">Nenhuma conta encontrada.</p>@endforelse</div><div class="mt-6">{{ $accounts->links('components.navigation.pagination') }}</div>
@endsection
