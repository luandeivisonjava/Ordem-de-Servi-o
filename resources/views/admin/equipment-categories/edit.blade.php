@extends('admin.equipments.layout')
@php($title='Editar categoria | Controle de Serviços')
@section('equipment-content')
 <h1 class="mb-8 text-3xl font-semibold">Editar categoria</h1>
 <x-admin.equipments.category-form :category="$category" :editing="true" />
@endsection
