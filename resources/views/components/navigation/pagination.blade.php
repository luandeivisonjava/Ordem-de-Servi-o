@php($resourceLabel = $resourceLabel ?? 'registros')
@if($paginator->hasPages())
<nav aria-label="Paginação de {{ $resourceLabel }}" class="space-y-4">
 <p class="text-sm text-muted">Exibindo {{ $paginator->firstItem() }} a {{ $paginator->lastItem() }} de {{ $paginator->total() }} {{ $resourceLabel }}</p>
 <div class="flex flex-wrap items-center gap-2">
  <x-buttons.button variant="secondary" :href="$paginator->previousPageUrl()" :disabled="$paginator->onFirstPage()" aria-label="Página anterior">Anterior</x-buttons.button>
  @foreach($elements as $element)
   @if(is_string($element))<span aria-hidden="true" class="px-2 text-muted">{{ $element }}</span>
   @else
    @foreach($element as $page=>$url)
     @if($page === $paginator->currentPage())
      <span aria-current="page" aria-label="Página {{ $page }}, atual" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-semibold text-white">{{ $page }}</span>
     @else
      <x-buttons.button variant="secondary" :href="$url" :aria-label="'Ir para a página '.$page">{{ $page }}</x-buttons.button>
     @endif
    @endforeach
   @endif
  @endforeach
  <x-buttons.button variant="secondary" :href="$paginator->nextPageUrl()" :disabled="!$paginator->hasMorePages()" aria-label="Próxima página">Próxima</x-buttons.button>
 </div>
</nav>
@endif
