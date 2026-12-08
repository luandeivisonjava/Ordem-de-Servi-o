@extends('admin.customers.layout')
@php($title = 'Editar cliente | Controle de Serviços')
@section('customer-content')
 <a href="{{ route('admin.customers.show', $customer) }}" class="text-sm text-blue-300">Voltar aos detalhes</a>
 <h1 class="mb-2 mt-4 text-3xl font-semibold">Editar cliente</h1>
 <p class="mb-8 text-sm text-muted">{{ $customer->name }} · Atualize os dados comerciais.</p>
 <x-admin.customers.form :customer="$customer" :action="route('admin.customers.update', $customer)" :editing="true" />
@endsection
