@extends('admin.stock.layout')
@php($title='Estoque de '.$stockProduct->name.' | Controle de Serviços')
@section('stock-content')<h1 class="text-3xl font-semibold">{{ $stockProduct->name }}</h1><p class="mt-2 text-muted">{{ $stockProduct->code }} · {{ $stockProduct->unit_of_measure->label() }}</p>@include('components.stock.product-panel')@endsection
