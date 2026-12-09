@props(['histories', 'internal' => false])
@php($events=['opened'=>'Abertura','received'=>'Recebimento','assigned'=>'Atribuição de técnico','assessment'=>'Avaliação registrada','quote_prepared'=>'Orçamento elaborado','quote_decided'=>'Decisão do orçamento','work_logged'=>'Atividade registrada','quality_checked'=>'Controle de qualidade','transition'=>'Mudança de etapa'])
<ol class="space-y-5">
 @forelse($histories as $history)
 <li class="border-l-2 border-blue-400/40 pl-4"><div class="flex flex-wrap justify-between gap-2"><strong class="text-sm">{{ $events[$history->event_type] ?? 'Evento' }}</strong><time class="text-xs text-muted" datetime="{{ $history->created_at->toIso8601String() }}">{{ $history->created_at->format('d/m/Y H:i') }}</time></div>
 <p class="mt-2 text-sm">{{ $history->new_status->label() }}</p>
 @if($internal)<p class="mt-2 text-xs text-muted">{{ $history->changedBy->name }}</p>@if($history->notes)<p class="mt-2 whitespace-pre-wrap break-words text-sm text-muted">{{ $history->notes }}</p>@endif @endif
 </li>
 @empty<li class="text-sm text-muted">Nenhum evento registrado.</li>@endforelse
</ol>
<div class="mt-5">{{ $histories->links('components.navigation.pagination') }}</div>
