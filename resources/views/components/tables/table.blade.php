@props(['caption'])
<div {{ $attributes->class('overflow-x-auto rounded-xl border border-secondary') }}>
 <table class="w-full text-left text-sm [&_th]:px-4 [&_th]:py-3 [&_th]:font-medium [&_th]:text-muted [&_td]:px-4 [&_td]:py-3 [&_tbody_tr]:border-t [&_tbody_tr]:border-secondary">
 <caption class="sr-only">{{ $caption }}</caption>
 <thead class="bg-secondary/50">{{ $head }}</thead>
 <tbody class="bg-surface">{{ $slot }}</tbody>
 </table>
</div>