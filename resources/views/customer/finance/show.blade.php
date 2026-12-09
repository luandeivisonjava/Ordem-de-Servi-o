@extends('customer.service-orders.layout')
@php($title='Minha conta financeira | Controle de Serviços')
@section('order-content')
<h1 class="mb-6 break-words text-3xl font-semibold">{{ $account->description }}</h1><x-cards.card title="Composição da conta"><x-finance.balance :account="$account" /><p class="mt-4 text-sm">Acréscimos: {{ \App\Support\Money::format($account->addition_cents) }} · Vencimento: {{ $account->due_on->format('d/m/Y') }}</p><div class="mt-5"><x-buttons.button :href="route('financial-accounts.statement',$account)">Gerar extrato PDF</x-buttons.button></div></x-cards.card><div class="mt-6"><x-finance.entries :entries="$entries" :account="$account" portal /></div>
@endsection
