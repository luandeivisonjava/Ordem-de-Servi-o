@extends('admin.finance.layout')
@section('finance-content')
@can('view',$account)<div class="mb-4"><x-buttons.button :href="route('admin.finance.accounts.statement',$account)" variant="secondary">Gerar extrato PDF</x-buttons.button></div>@endcan
<div class="mb-6"><h2 class="break-words text-2xl font-semibold">{{ $account->description }}</h2><p class="mt-2 text-muted">{{ $account->counterparty_snapshot }} · {{ $account->type==='receivable'?'Conta a receber':'Conta a pagar' }}</p></div>
<x-cards.card title="Resumo da conta"><x-finance.balance :account="$account" /><dl class="mt-6 grid gap-4 sm:grid-cols-2"><x-admin.customers.detail label="Categoria" :value="$account->category->name" /><x-admin.customers.detail label="Acréscimo / juros" :value="\App\Support\Money::format($account->addition_cents)" /><x-admin.customers.detail label="Emissão" :value="$account->issued_on->format('d/m/Y')" /><x-admin.customers.detail label="Vencimento" :value="$account->due_on->format('d/m/Y')" /><x-admin.customers.detail label="Responsável" :value="$account->createdBy->name" /><x-admin.customers.detail label="Observações" :value="$account->notes" /></dl>
@if($account->serviceOrder)<a class="mt-4 inline-block text-sm text-blue-300" href="{{ route('admin.service-orders.show',$account->serviceOrder) }}">{{ $account->serviceOrder->order_number }} · orçamento versão {{ $account->quote->version }}</a>
@endif
@can('manage',\App\Models\FinancialAccount::class)@if(!$account->service_order_id && $account->status!=='cancelled' && $entries->total()===0)<div class="mt-4"><x-buttons.button variant="secondary" :href="route('admin.finance.accounts.edit',$account)">Editar dados</x-buttons.button></div>
@endif @endcan</x-cards.card>
<div class="mt-6 grid items-start gap-6 xl:grid-cols-2">
@if($account->status!=='cancelled' && $account->balance()>0)@can('settle',$account)<x-cards.card :title="$account->type==='receivable'?'Registrar recebimento':'Registrar pagamento'"><x-finance.settlement-form :account="$account" /></x-cards.card>
@endcan @endif
@if($account->status!=='cancelled')@can('administrative',\App\Models\FinancialAccount::class)<x-cards.card title="Operações administrativas">
@foreach(['discount'=>'Autorizar desconto total','cancel'=>'Cancelar conta'] as $action=>$label)<details class="mb-4 rounded-xl border border-secondary p-4"><summary class="cursor-pointer text-sm">{{ $label }}</summary><form method="POST" action="{{ route('admin.finance.accounts.'.$action,$account) }}" class="mt-4 space-y-4">
@csrf @if($action==='discount')<x-service-orders.input name="discount" label="Desconto total autorizado (R$)" inputmode="decimal" required />
@endif<x-service-orders.input :name="'reason'" label="Justificativa" multiline required maxlength="5000" /><x-finance.confirmation /><x-buttons.button type="submit" variant="secondary">{{ $label }}</x-buttons.button></form></details>
@endforeach</x-cards.card>
@endcan @endif</div>
<div class="mt-6"><x-cards.card title="Recebimentos, pagamentos e estornos"><x-finance.entries :entries="$entries" :account="$account" /></x-cards.card></div><div class="mt-6"><x-cards.card title="Histórico da conta">
@include('components.finance.history-list')</x-cards.card></div>
@endsection
