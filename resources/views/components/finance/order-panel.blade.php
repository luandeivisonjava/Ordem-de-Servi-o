<x-cards.card title="Financeiro da ordem">
@if($order->latestQuote?->status==='approved')<p class="mb-4 text-sm text-muted">Orçamento aprovado: {{ \App\Support\Money::format(\App\Support\Money::cents($order->latestQuote->total)) }}</p>
@endif
@if($financialAccount)
<x-finance.balance :account="$financialAccount" />
@can('view',$financialAccount)<div class="my-4"><x-buttons.button :href="route('financial-accounts.statement',$financialAccount)" variant="secondary">Gerar extrato PDF</x-buttons.button></div>@endcan
@unless($portal)@can('view',$financialAccount)<div class="my-5"><x-buttons.button :href="route('admin.finance.accounts.show',$financialAccount)" variant="secondary">Consultar conta e registrar recebimento</x-buttons.button></div>
@endcan @endunless
<div class="mt-6"><x-finance.entries :entries="$financialEntries" :portal="$portal" /></div>
@else<p class="text-sm text-muted">Nenhuma obrigação financeira registrada. Orçamentos rejeitados ou sem valor positivo não geram cobrança.</p>
@if(!$portal && $order->latestQuote?->status==='approved' && in_array(auth()->user()->role->value,['admin','finance','attendant']))<form class="mt-4 space-y-4" method="POST" action="{{ route('admin.finance.orders.sync',$order) }}">
@csrf<x-finance.confirmation /><x-buttons.button type="submit">Integrar orçamento aprovado</x-buttons.button></form>
@endif
@endif
</x-cards.card>
