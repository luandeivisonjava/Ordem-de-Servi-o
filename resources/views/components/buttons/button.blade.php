@props(['href' => null, 'variant' => 'primary', 'type' => 'button', 'disabled' => false])
@php
 $variants = [
 'primary' => 'bg-accent text-white hover:bg-blue-500',
 'secondary' => 'border border-secondary bg-surface text-content hover:bg-secondary',
 'danger' => 'bg-red-600 text-white hover:bg-red-500',
 ];
 $classes = 'inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50 '.($variants[$variant] ?? $variants['primary']);
@endphp
@if($href && !$disabled)
 <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@elseif($href)
 <span aria-disabled="true" {{ $attributes->class($classes.' cursor-not-allowed opacity-50') }}>{{ $slot }}</span>
@else
 <button type="{{ $type }}" @disabled($disabled) {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif