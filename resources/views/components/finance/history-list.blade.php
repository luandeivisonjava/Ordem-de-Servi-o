<ol class="space-y-4">
@forelse($histories as $history)<li class="border-l-2 border-secondary pl-4"><p class="text-xs text-muted">{{ $history->created_at->format('d/m/Y H:i:s') }} · {{ $history->performedBy->name }}</p><p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $history->description }}</p><p class="mt-1 text-xs text-muted">Líquido: {{ \App\Support\Money::format((int)$history->snapshot['net_cents']) }} · Liquidado: {{ \App\Support\Money::format((int)$history->snapshot['settled_cents']) }}</p>
<a class="text-xs text-blue-300" href="{{ route('admin.finance.accounts.show',$history->financial_account_id) }}">Consultar conta</a>
</li>
@empty<li class="text-sm text-muted">Nenhuma operação registrada.</li>
@endforelse</ol><div class="mt-4">{{ $histories->links('components.navigation.pagination') }}</div>
