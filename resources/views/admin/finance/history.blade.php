@extends('admin.finance.layout')
@section('finance-content')<x-cards.card title="Histórico financeiro">
@include('components.finance.history-list')</x-cards.card>
@endsection
