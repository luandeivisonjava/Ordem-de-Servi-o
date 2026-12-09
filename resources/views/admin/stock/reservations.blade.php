@extends('admin.stock.layout')
@php($title='Reservas | Controle de Serviços')
@section('stock-content')<h1 class="mb-6 text-3xl font-semibold">Reservas de estoque</h1><x-stock.reservations :reservations="$reservations" />@endsection
