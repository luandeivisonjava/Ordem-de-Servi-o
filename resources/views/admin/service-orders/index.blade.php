@extends('admin.service-orders.layout')
@php($title='Ordens de serviço | Controle de Serviços')
@section('order-content')
 <div class="mb-8 flex flex-wrap justify-between gap-4"><div><p class="text-sm text-blue-300">Operação técnica</p><h1 class="mt-2 text-3xl font-semibold">Ordens de serviço</h1><p class="mt-2 text-sm text-muted">Acompanhe cada atendimento, do recebimento à entrega.</p></div>@can('create',\App\Models\ServiceOrder::class)<x-buttons.button :href="route('admin.service-orders.create')">Abrir ordem de serviço</x-buttons.button>@endcan</div>
 <div class="mb-6 grid grid-cols-2 gap-3 lg:grid-cols-5">@foreach(['open'=>'Abertas','under_evaluation'=>'Em avaliação','awaiting_approval'=>'Aguardando aprovação','in_progress'=>'Em execução','ready_for_delivery'=>'Prontas para entrega'] as $status=>$label)<x-cards.card><p class="text-xs text-muted">{{ $label }}</p><p class="mt-3 text-3xl font-semibold">{{ $counts[$status] ?? 0 }}</p></x-cards.card>@endforeach</div>
 <x-cards.card title="Pesquisar atendimentos"><form method="GET" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
 <x-service-orders.input name="search" label="Número, cliente ou equipamento" :value="$filters['search'] ?? ''" maxlength="100" />
 <x-forms.select-field name="status" label="Status" :options="[''=>'Todos']+\App\Enums\ServiceOrderStatus::options()" :value="$filters['status'] ?? ''" />
 <x-forms.select-field name="priority" label="Prioridade" :options="[''=>'Todas']+\App\Enums\ServiceOrderPriority::options()" :value="$filters['priority'] ?? ''" />
 <x-forms.select-field name="technician_id" label="Técnico" :options="[''=>'Todos']+$technicians->pluck('name','id')->all()" :value="$filters['technician_id'] ?? ''" />
 <x-service-orders.input name="from" label="Abertas a partir de" type="date" :value="$filters['from'] ?? ''" />
 <x-service-orders.input name="until" label="Abertas até" type="date" :value="$filters['until'] ?? ''" />
 <x-forms.select-field name="sort" label="Ordenação" :options="['newest'=>'Mais recentes','oldest'=>'Mais antigas']" :value="$filters['sort'] ?? 'newest'" />
 <div class="flex items-end gap-3"><x-buttons.button type="submit">Filtrar</x-buttons.button><x-buttons.button variant="secondary" :href="route('admin.service-orders.index')">Limpar</x-buttons.button></div>
 </form></x-cards.card>
 <div class="mt-6"><x-service-orders.table :orders="$orders" /></div>
@endsection
