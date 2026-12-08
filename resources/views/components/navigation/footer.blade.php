@props(['context' => null])
<footer {{ $attributes->class('border-t border-secondary bg-surface') }}>
 <div class="page-container flex flex-wrap items-center justify-between gap-2 py-5 text-xs text-muted">
 <span>Controle de Serviços &copy; {{ date('Y') }}</span>
 @if($context)<span>{{ $context }}</span>@endif
 {{ $slot }}
 </div>
</footer>