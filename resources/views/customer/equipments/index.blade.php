@extends('customer.service-orders.layout')
@php($title='Meus equipamentos | Controle de Serviços')
@section('order-content')
<h1 class="mb-6 text-3xl font-semibold">Meus equipamentos</h1><form method="GET" class="mb-6 flex flex-wrap items-end gap-3"><x-service-orders.input name="search" label="Nome ou número de série" :value="request('search')" maxlength="100" /><x-buttons.button type="submit">Pesquisar</x-buttons.button></form>
<div class="grid gap-4 sm:grid-cols-2">@forelse($equipments as $equipment)<x-cards.card><a class="font-semibold text-blue-300" href="{{ route('portal.equipments.show',$equipment) }}">{{ $equipment->name }}</a><p class="mt-3 text-sm text-muted">{{ $equipment->category->name }} · {{ $equipment->serial_number ?? 'Sem número de série' }}</p></x-cards.card>@empty<p class="text-muted">Nenhum equipamento encontrado.</p>@endforelse</div><div class="mt-6">{{ $equipments->links('components.navigation.pagination') }}</div>
@endsection
