@auth
@php($unread = auth()->user()->inbox()->whereNull('read_at')->count())
<a href="{{ route('notifications.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-secondary px-3 py-2 text-sm hover:bg-secondary" aria-label="Notificações: {{ $unread }} não lidas">
<svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
<span>{{ $unread }}<span class="sr-only"> não lidas</span></span></a>
@endauth
