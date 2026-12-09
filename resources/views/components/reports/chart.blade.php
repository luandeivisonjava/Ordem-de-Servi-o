@props(['title', 'rows'])
@php($maximum = max([1, ...array_map(fn($row)=>abs($row['value']),$rows)]))
<x-cards.card :title="$title">
<div class="max-h-80 space-y-4 overflow-y-auto pr-2" role="img" aria-label="{{ $title }}; valores detalhados a seguir">
@forelse($rows as $row)
    <div><div class="mb-1.5 flex items-start justify-between gap-3 text-xs"><span class="min-w-0 break-words text-muted">{{ $row['label'] }}</span><span class="shrink-0">{{ $row['display'] ?? $row['value'] }}</span></div><div class="h-2 rounded-full bg-secondary"><div class="h-2 rounded-full {{ $row['value']<0 ? 'bg-amber-400' : 'bg-accent' }}" style="width: {{ max(0,min(100,round(abs($row['value'])/$maximum*100,2))) }}%"></div></div></div>
@empty
    <p class="py-6 text-sm text-muted">Sem eventos no período selecionado.</p>
@endforelse
</div>
</x-cards.card>
