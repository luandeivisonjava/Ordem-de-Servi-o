@extends('admin.finance.layout')
@section('finance-content')
@include('components.finance.period-filter')
<p class="mb-4 text-sm text-muted">Movimentos efetivos de {{ $from->format('d/m/Y') }} a {{ $until->format('d/m/Y') }}.</p>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
@foreach(['Receitas recebidas (líquidas de estornos)'=>$netReceipts,'Despesas pagas (líquidas de estornos)'=>$netExpenses,'Saldo do período'=>$balance,'Contas a receber em aberto'=>(int)($openTotals['receivable']??0),'Contas a pagar em aberto'=>(int)($openTotals['payable']??0)] as $label=>$value)<x-cards.card :title="$label"><p class="break-words text-2xl font-semibold">{{ \App\Support\Money::format($value) }}</p></x-cards.card>
@endforeach<x-cards.card title="Contas vencidas"><p class="text-2xl font-semibold">{{ $overdueCount }}</p></x-cards.card></div>
<div class="mt-6 grid items-start gap-6 xl:grid-cols-2"><x-cards.card title="Próximos vencimentos e pendências"><div class="space-y-4">
@forelse($upcoming as $account)<a class="block rounded-lg border border-secondary p-3" href="{{ route('admin.finance.accounts.show',$account) }}"><p class="break-words">{{ $account->description }}</p><p class="mt-1 text-sm text-muted">{{ $account->due_on->format('d/m/Y') }} · {{ $account->type==='receivable'?'A receber':'A pagar' }} · {{ \App\Support\Money::format($account->balance()) }}</p></a>
@empty<p class="text-muted">Nenhuma pendência.</p>
@endforelse</div></x-cards.card><x-cards.card title="Evolução diária"><x-finance.daily-chart :rows="$daily" /></x-cards.card></div>
<div class="mt-6"><x-cards.card title="Recebimentos e pagamentos recentes"><x-finance.entries :entries="$cashEntries" /></x-cards.card></div>
@endsection
