@extends('admin.finance.layout')
@section('finance-content')
@include('components.finance.period-filter')
<p class="mb-4 text-sm text-muted">Data efetiva: {{ $from->format('d/m/Y') }} a {{ $until->format('d/m/Y') }}. Contas pendentes não compõem o caixa.</p>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
@foreach(['Entradas'=>$incoming,'Saídas'=>$outgoing,'Saldo do período'=>$balance,'Saldo acumulado até o fim do período'=>$accumulated] as $label=>$value)<x-cards.card :title="$label"><p class="break-words text-xl font-semibold">{{ \App\Support\Money::format($value) }}</p></x-cards.card>
@endforeach</div>
<div class="mt-6 grid gap-6 lg:grid-cols-3"><x-cards.card title="Recebimentos líquidos por forma">
@forelse($methods as $row)<p class="mb-3 text-sm">{{ \App\Services\Finance\FinancialService::METHODS[$row->payment_method] }}: {{ \App\Support\Money::format((int)$row->total) }}</p>
@empty<p class="text-sm text-muted">Sem recebimentos.</p>
@endforelse</x-cards.card><x-cards.card title="Despesas líquidas por categoria">
@forelse($expenseCategories as $row)<p class="mb-3 text-sm">{{ $row->category_snapshot }}: {{ \App\Support\Money::format((int)$row->total) }}</p>
@empty<p class="text-sm text-muted">Sem pagamentos.</p>
@endforelse</x-cards.card><x-cards.card title="Evolução diária"><x-finance.daily-chart :rows="$daily" /></x-cards.card></div>
<div class="mt-6"><x-cards.card title="Movimentos efetivos"><x-finance.entries :entries="$cashEntries" /></x-cards.card></div>
@endsection
