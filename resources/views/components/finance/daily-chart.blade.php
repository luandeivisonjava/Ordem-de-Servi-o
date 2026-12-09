@props(['rows'])
@php
    $peak = max(1, (int) $rows->max(fn ($row) => abs((int) $row->total)));
@endphp
<div class="space-y-4" role="img" aria-label="Saldo diário de caixa; azul para positivo e vermelho para negativo">
@forelse($rows as $row)
<div><div class="mb-2 flex flex-wrap justify-between gap-2 text-xs"><span class="text-muted">{{ \Illuminate\Support\Carbon::parse($row->day)->format('d/m/Y') }}</span><span>{{ \App\Support\Money::format((int)$row->total) }}</span></div><div class="h-2 overflow-hidden rounded-full bg-secondary"><div class="h-2 rounded-full {{ (int)$row->total<0?'bg-red-400':'bg-accent' }}" style="width: {{ min(100,max(1,intdiv(abs((int)$row->total),max(1,intdiv($peak,100))))) }}%"></div></div></div>
@empty
<p class="text-sm text-muted">Nenhuma movimentação no período.</p>
@endforelse
</div>
