@extends('admin.customers.layout')
@php($title = 'Cadastrar cliente | Controle de Serviços')
@section('customer-content')
 <a href="{{ route('admin.customers.index') }}" class="text-sm text-blue-300">Clientes</a>
 <h1 class="mb-2 mt-4 text-3xl font-semibold">Cadastrar cliente</h1>
 <p class="mb-8 text-sm text-muted">Cadastre uma pessoa ou empresa, mesmo sem conta de acesso.</p>
 <x-admin.customers.form :customer="$customer" :action="route('admin.customers.store')" />
@endsection
