@extends('customer.service-orders.layout')
@php($title='Minhas ordens de serviço | Controle de Serviços')
@section('order-content')
 <p class="text-sm text-blue-300">Portal do cliente</p><h1 class="mt-2 text-3xl font-semibold">Minhas ordens de serviço</h1><p class="mb-8 mt-3 text-muted">Acompanhe o atendimento e decida sobre os seus orçamentos.</p>
 <x-cards.card><form method="GET" class="grid gap-4 sm:grid-cols-3"><x-service-orders.input name="search" label="Número ou equipamento" :value="request('search')" maxlength="100" /><x-forms.select-field name="status" label="Status" :options="[''=>'Todos']+\App\Enums\ServiceOrderStatus::options()" :value="request('status')" /><div class="flex items-end"><x-buttons.button type="submit">Filtrar</x-buttons.button></div></form></x-cards.card>
 <div class="mt-6"><x-service-orders.table :orders="$orders" portal /></div>
@endsection
