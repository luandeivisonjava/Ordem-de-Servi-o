@extends('admin.team.layout')
@section('team-content')<div class="mb-6"><h2 class="text-2xl font-semibold">{{ $order->order_number }}</h2><p class="mt-2 text-sm text-muted">Responsável atual: {{ $order->assignedTechnician?->name ?? 'Não atribuído' }}</p></div><div class="grid items-start gap-6 lg:grid-cols-2"><x-cards.card title="Atribuir ou transferir OS"><x-team.assignment-form :order="$order" :technicians="$technicians" /></x-cards.card><x-cards.card title="Linha do tempo das atribuições"><x-team.assignments :assignments="$assignments" /></x-cards.card></div>
@endsection
