<div class="mb-6 flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-xl font-semibold">Minha operação técnica</h2><p class="mt-2 text-sm text-muted">Somente suas atribuições atuais. Acesse cada OS para avaliação, execução, testes e conclusão.</p></div><x-buttons.button variant="secondary" :href="route('admin.service-orders.index')">Consultar minhas ordens</x-buttons.button></div>
<div class="mb-6 grid gap-4 sm:grid-cols-3">
@foreach(['under_evaluation'=>'Em avaliação','in_progress'=>'Em execução','quality_check'=>'Controle de qualidade'] as $state=>$label)
<x-cards.card :title="$label"><p class="text-3xl font-semibold">{{ $technicalCounts[$state] ?? 0 }}</p></x-cards.card>
@endforeach
</div><x-cards.card title="Minhas OS ativas"><x-service-orders.table :orders="$technicalOrders" /></x-cards.card>
