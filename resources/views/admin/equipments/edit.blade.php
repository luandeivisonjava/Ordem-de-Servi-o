@extends('admin.equipments.layout')
@php($title='Editar equipamento | Controle de Serviços')
@section('equipment-content')
 <a href="{{ route('admin.equipments.show',$equipment) }}" class="text-sm text-blue-300">Voltar aos detalhes</a>
 <h1 class="mb-3 mt-4 text-3xl font-semibold">Editar equipamento</h1>
 <p class="mb-8 text-sm text-muted">{{ $equipment->name }} · Os registros são preservados ao inativar.</p>
 <x-admin.equipments.form :equipment="$equipment" :customers="$customers" :categories="$categories" :selected-customer="$selectedCustomer" :selected-category="$selectedCategory" :editing="true" />
@endsection
