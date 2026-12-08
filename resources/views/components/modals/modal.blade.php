@props(['id', 'title'])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" {{ $attributes->class('fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-secondary bg-surface p-6 text-content shadow-2xl backdrop:bg-black/70') }}>
 <div class="mb-5 flex items-start justify-between gap-4">
 <h2 id="{{ $id }}-title" class="text-lg font-semibold">{{ $title }}</h2>
 <button type="button" data-dialog-close="{{ $id }}" aria-label="Fechar janela" class="rounded-lg px-2 text-muted hover:bg-secondary hover:text-content"><span aria-hidden="true">&times;</span></button>
 </div>
 {{ $slot }}
 @isset($footer)<div class="mt-6 flex flex-wrap justify-end gap-3">{{ $footer }}</div>@endisset
</dialog>