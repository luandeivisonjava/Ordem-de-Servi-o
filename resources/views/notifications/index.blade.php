@extends(auth()->user()->role->value === 'customer' ? 'customer.service-orders.layout' : 'layouts.admin')
@php($title = 'Notificações | Controle de Serviços')
@section('content')
<x-auth.feedback />
@if($errors->any())<x-alerts.alert class="mb-5" variant="danger">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</x-alerts.alert>@endif
<h1 class="mb-6 text-3xl font-semibold">Notificações</h1>
<form method="GET" class="mb-6 flex flex-wrap items-end gap-3"><x-forms.select-field name="state" label="Estado" :options="[''=>'Todas','unread'=>'Não lidas','read'=>'Lidas']" :value="$filters['state'] ?? ''" /><x-forms.select-field name="kind" label="Tipo" :options="[''=>'Todos', ...\App\Services\Notifications\InternalNotifications::KINDS]" :value="$filters['kind'] ?? ''" /><x-buttons.button type="submit">Filtrar</x-buttons.button></form>
<div class="space-y-4">@forelse($notifications as $item)
<x-cards.card><div class="flex flex-wrap items-start justify-between gap-3"><h2 class="break-words font-semibold">{{ $item->data['title'] ?? 'Notificação' }}</h2><x-badges.badge>{{ $item->read_at ? 'Lida' : 'Não lida' }}</x-badges.badge></div><p class="mt-3 whitespace-pre-wrap break-words text-muted">{{ $item->data['message'] ?? '' }}</p><p class="my-3 text-xs text-muted">{{ $item->created_at->format('d/m/Y H:i') }}</p><div class="flex flex-wrap gap-3">
@if ($item->reference_available)
<x-buttons.button variant="secondary" :href="route('notifications.open',$item->id)">Consultar referência</x-buttons.button>
@endif
@unless($item->read_at)<form method="POST" action="{{ route('notifications.read',$item->id) }}">@csrf @method('PATCH')<x-buttons.button type="submit">Marcar como lida</x-buttons.button></form>@endunless</div></x-cards.card>
@empty<x-cards.card><p class="text-muted">Nenhuma notificação encontrada.</p></x-cards.card>@endforelse</div>
<div class="mt-6">{{ $notifications->links('components.navigation.pagination') }}</div>
@endsection
