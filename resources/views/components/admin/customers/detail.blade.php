@props(['label', 'value' => null])
<div class="min-w-0"><dt class="text-sm text-muted">{{ $label }}</dt><dd class="mt-1 break-words text-sm leading-6">{{ $value !== null && $value !== '' ? $value : 'Não informado' }}</dd></div>
