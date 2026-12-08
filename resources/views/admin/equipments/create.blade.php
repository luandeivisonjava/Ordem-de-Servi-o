@extends('admin.equipments.layout')
@php($title='Cadastrar equipamento | Controle de Serviços')
@section('equipment-content')
 <a href="{{ route('admin.equipments.index') }}" class="text-sm text-blue-300">Equipamentos</a>
 <h1 class="mb-3 mt-4 text-3xl font-semibold">Cadastrar equipamento</h1>
 <p class="mb-8 text-sm text-muted">Eletrodomésticos, eletrônicos, equipamentos industriais e muito mais.</p>
 <x-admin.equipments.form :equipment="$equipment" :customers="$customers" :categories="$categories" :selected-customer="$selectedCustomer" :selected-category="$selectedCategory" />
@endsection
