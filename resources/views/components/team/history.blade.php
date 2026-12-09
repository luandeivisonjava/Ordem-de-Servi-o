<ol class="space-y-4">
@forelse($histories as $history)
<li class="border-l-2 border-secondary pl-4"><p class="text-xs text-muted">{{ $history->created_at->format('d/m/Y H:i:s') }} · {{ $history->performedBy?->name ?? ($history->event==='legacy_reference'?'Referência de implantação':'Solicitação pública') }}</p><p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $history->reason }}</p>
@if(isset($history->snapshot['request_id']))<p class="mt-2 text-xs text-muted">{{ ['requested'=>'Solicitado','sent'=>'Aceito pelo transporte','failed'=>'Não concluído'][$history->snapshot['state']] }} · Referência: {{ $history->snapshot['request_id'] }}</p>
@else<p class="mt-2 text-xs text-muted">{{ $history->snapshot['name'] ?? '' }} · {{ \App\Enums\UserRole::tryFrom($history->snapshot['role'] ?? '')?->label() }}</p>
@endif</li>
@empty
<li class="text-sm text-muted">Nenhuma alteração registrada.</li>
@endforelse
</ol><div class="mt-4">{{ $histories->links('components.navigation.pagination') }}</div>
