@props(['assignments','showOrder'=>false])
<ol class="space-y-4">
@forelse($assignments as $assignment)
<li class="rounded-xl border border-secondary p-4">
@if($showOrder)<a class="text-sm text-blue-300" href="{{ route('admin.service-orders.show',$assignment->service_order_id) }}">{{ $assignment->serviceOrder->order_number }}</a>
@endif
<p class="mt-1 text-sm font-medium">{{ $assignment->previousTechnician?->name ?? 'Sem responsável anterior' }} → {{ $assignment->technician?->name ?? 'Sem atribuição' }}</p><p class="mt-2 text-xs text-muted">{{ $assignment->started_at->format('d/m/Y H:i:s') }} · {{ $assignment->assignedBy?->name ?? 'Referência histórica; responsável não informado' }}</p><p class="mt-2 whitespace-pre-wrap break-words text-sm text-muted">{{ $assignment->notes }}</p>
@if($assignment->availability_override)<p class="mt-2 text-xs text-amber-200">Exceção administrativa de disponibilidade</p>
@endif<p class="mt-2 text-xs text-muted">{{ $assignment->ended_at ? 'Encerramento da atribuição: '.$assignment->ended_at->format('d/m/Y H:i:s') : 'Atribuição atual' }}</p></li>
@empty
<li class="text-sm text-muted">Nenhuma atribuição registrada.</li>
@endforelse
</ol>
@if($assignments instanceof \Illuminate\Contracts\Pagination\Paginator)<div class="mt-4">{{ $assignments->links('components.navigation.pagination') }}</div>
@endif
