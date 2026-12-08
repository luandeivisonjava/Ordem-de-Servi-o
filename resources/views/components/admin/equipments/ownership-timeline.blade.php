@props(['histories'])
<x-cards.card title="Histórico de proprietários" description="Registros de cadastro e transferência deste equipamento.">
    <ol class="space-y-6">
        @forelse($histories as $history)
            <li class="border-l-2 border-blue-400/40 pl-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-medium">{{ $history->event_type->label() }}</h3>
                    <time datetime="{{ $history->created_at->toIso8601String() }}" class="text-xs text-muted">{{ $history->created_at->format('d/m/Y H:i') }}</time>
                </div>
                <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                    @if($history->previousCustomer)
                        <div><dt class="text-muted">Proprietário anterior</dt><dd class="mt-1 break-words">{{ $history->previousCustomer->name }}</dd></div>
                    @endif
                    <div><dt class="text-muted">{{ $history->previous_customer_id ? 'Novo proprietário' : 'Proprietário de referência inicial' }}</dt><dd class="mt-1 break-words">{{ $history->newCustomer->name }}</dd></div>
                    @if($history->transferredBy)
                        <div><dt class="text-muted">Administrador responsável</dt><dd class="mt-1 break-words">{{ $history->transferredBy->name }}</dd></div>
                    @endif
                </dl>
                @if($history->notes)
                    <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-6 text-muted">{{ $history->notes }}</p>
                @endif
            </li>
        @empty
            <li class="text-sm text-muted">Nenhum registro de proprietário disponível.</li>
        @endforelse
    </ol>
    <div class="mt-5">{{ $histories->links('components.navigation.pagination') }}</div>
</x-cards.card>
