@extends('customer.service-orders.layout')
@php($title=$equipment->name.' | Controle de Serviços')
@section('order-content')
<h1 class="mb-6 break-words text-3xl font-semibold">{{ $equipment->name }}</h1><x-cards.card title="Identificação"><dl class="grid gap-4 sm:grid-cols-2">@foreach(['Categoria'=>$equipment->category->name,'Marca'=>$equipment->brand,'Modelo'=>$equipment->model,'Número de série'=>$equipment->serial_number] as $label=>$value)<x-admin.customers.detail :label="$label" :value="$value" />@endforeach</dl></x-cards.card><h2 class="mb-4 mt-8 text-xl font-semibold">Meus atendimentos deste equipamento</h2><x-service-orders.table :orders="$orders" portal />
@endsection
