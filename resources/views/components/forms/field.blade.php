@props(['id', 'label', 'hint' => null, 'error' => null, 'required' => false])
<div {{ $attributes->class('space-y-2') }}>
 <label for="{{ $id }}" class="block text-sm font-medium">{{ $label }} @if($required)<span aria-hidden="true">*</span><span class="sr-only"> (obrigatório)</span>@endif</label>
 {{ $slot }}
 @if($hint)<p id="{{ $id }}-hint" class="text-xs text-muted">{{ $hint }}</p>@endif
 @if($error)<p id="{{ $id }}-error" class="text-xs text-red-300">{{ $error }}</p>@endif
</div>