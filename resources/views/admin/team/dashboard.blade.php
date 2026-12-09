@extends('admin.team.layout')
@section('team-content')
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
@foreach(['Funcionários ativos'=>$activeEmployees,'Técnicos ativos'=>$activeTechnicians,'Técnicos disponíveis'=>$availableTechnicians,'Técnicos ativos indisponíveis'=>$unavailableTechnicians,'OS ativas atribuídas'=>$assignedOrders,'OS ativas sem técnico'=>$unassignedOrders] as $label=>$value)
<x-cards.card :title="$label"><p class="text-3xl font-semibold">{{ $value }}</p></x-cards.card>
@endforeach
</div><div class="mt-6"><x-cards.card title="Distribuição atual de trabalho"><x-team.workload-table :technicians="$technicians" /></x-cards.card></div><div class="mt-6"><x-cards.card title="Últimas atribuições"><x-team.assignments :assignments="$assignments" show-order /></x-cards.card></div>
@endsection
