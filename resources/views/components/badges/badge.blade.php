@props(['variant' => 'info'])
@php
 $variants = [
 'info' => 'border-blue-400/30 bg-blue-400/10 text-blue-200',
 'success' => 'border-emerald-400/30 bg-emerald-400/10 text-emerald-200',
 'warning' => 'border-amber-400/30 bg-amber-400/10 text-amber-200',
 'danger' => 'border-red-400/30 bg-red-400/10 text-red-200',
 'neutral' => 'border-secondary bg-secondary text-muted',
 ];
@endphp
<span {{ $attributes->class('inline-flex items-center rounded-full border px-2.5 py-1 text-xs font-medium '.($variants[$variant] ?? $variants['info'])) }}>{{ $slot }}</span>