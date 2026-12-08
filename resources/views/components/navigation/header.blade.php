@props(['items' => [], 'label' => 'Navegação principal', 'compact' => false])
<header {{ $attributes->class('border-b border-secondary bg-surface') }}>
 <div class="page-container flex flex-wrap items-center justify-between gap-4 py-4">
 <x-navigation.brand />
 <div @class(['flex flex-wrap items-center gap-3', 'lg:order-3' => $compact])>{{ $actions ?? '' }}</div>
 @if(count($items))
 <div @class(['w-full border-t border-secondary pt-3', 'lg:order-2 lg:w-auto lg:border-0 lg:pt-0' => $compact])>
 <div class="hidden md:block"><x-navigation.menu :items="$items" :label="$label" /></div>
 <details class="md:hidden">
 <summary class="rounded-lg px-3 py-2 text-sm">Menu de navegação</summary>
 <x-navigation.menu :items="$items" :label="$label" class="pt-2" />
 </details>
 </div>
 @endif
 </div>
</header>
