@extends('admin.stock.layout')
@php($title='Materiais da '.$order->order_number.' | Controle de Serviços')
@section('stock-content')<a class="text-sm text-blue-300" href="{{ route('admin.service-orders.show',$order) }}">Voltar à OS</a><h1 class="mb-6 mt-3 text-3xl font-semibold">{{ $order->order_number }} · Materiais</h1>@include('components.stock.order-materials')@endsection
