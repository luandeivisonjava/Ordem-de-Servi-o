@props(['title' => null, 'description' => null])
<section {{ $attributes->class('rounded-2xl border border-secondary bg-surface p-5 sm:p-6') }}>
 @if($title || $description || isset($actions))
 <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
 <div>
 @if($title)<h2 class="text-base font-semibold">{{ $title }}</h2>@endif
 @if($description)<p class="mt-1 text-sm text-muted">{{ $description }}</p>@endif
 </div>
 {{ $actions ?? '' }}
 </div>
 @endif
 {{ $slot }}
 @isset($footer)<div class="mt-5 border-t border-secondary pt-4">{{ $footer }}</div>@endisset
</section>