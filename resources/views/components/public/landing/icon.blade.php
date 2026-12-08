@props(['name' => 'layers'])
@php
 $paths = ['layers' => 'M4 7l8-4 8 4-8 4-8-4Zm0 5 8 4 8-4M4 17l8 4 8-4',
 'grid' => 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
 'clipboard' => 'M9 4H5v17h14V4h-4M9 3h6v4H9zM8 12h8M8 16h6',
 'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M15 3a4 4 0 0 1 0 8M22 21v-2a4 4 0 0 0-3-3.87M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
 'device' => 'M4 3h16v13H4zM2 20h20M9 16v4m6-4v4',
 'tool' => 'M14 6a5 5 0 0 0-6 6L2 18l4 4 6-6a5 5 0 0 0 6-6l-4 4-4-4 4-4Z',
 'wallet' => 'M3 5h16v15H3zM3 5V3h14v2M15 10h6v5h-6z',
 'box' => 'm12 3 9 5v9l-9 5-9-5V8l9-5ZM3 8l9 5 9-5M12 13v9M7 6l9 5',
 'chart' => 'M3 3v18h18M7 16v-5m5 5V7m5 9v-8',
 'portal' => 'M4 3h16v18H4zM4 8h16M8 5h1m3 7 3 3-3 3m-4-3h7',
 'check' => 'm5 12 4 4L19 6',
 'camera' => 'M3 7h4l2-3h6l2 3h4v13H3zM16 13a4 4 0 1 1-8 0 4 4 0 0 1 8 0'];
@endphp
<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" {{ $attributes->class('size-6') }}><path d="{{ $paths[$name] ?? $paths['layers'] }}" /></svg>