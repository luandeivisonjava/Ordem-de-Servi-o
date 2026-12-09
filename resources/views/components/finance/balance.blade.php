@props(['account'])
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
@foreach(['original_cents'=>'Valor original','discount_cents'=>'Desconto autorizado','net_cents'=>'Valor líquido','settled_cents'=> $account->type==='receivable' ? 'Total recebido':'Total pago'] as $field=>$label)<div class="min-w-0"><p class="text-xs text-muted">{{ $label }}</p><p class="mt-1 break-words font-semibold">{{ \App\Support\Money::format($account->$field) }}</p></div>
@endforeach
<div><p class="text-xs text-muted">Saldo pendente</p><p class="mt-1 font-semibold text-blue-300">{{ \App\Support\Money::format($account->balance()) }}</p></div><div><x-badges.badge>{{ $account->label() }}</x-badges.badge>
@if($account->overdue())<span class="ml-2 text-sm text-red-300">Em atraso</span>
@endif</div>
</div>
