@extends('admin.equipments.layout')
@php($title='Cadastrar categoria | Controle de Serviços')
@section('equipment-content')
 <h1 class="mb-8 text-3xl font-semibold">Cadastrar categoria</h1>
 <x-admin.equipments.category-form :category="$category" />
@endsection
