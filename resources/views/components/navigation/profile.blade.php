@props(['userName' => 'Perfil'])
<details class="relative">
 <summary class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-secondary">
 <span aria-hidden="true" class="grid size-8 place-items-center rounded-full bg-secondary text-muted">{{ mb_substr($userName, 0, 1) }}</span>
 <span>{{ $userName }}</span>
 </summary>
 <div class="absolute right-0 z-30 mt-2 w-56 rounded-xl border border-secondary bg-surface p-2 shadow-xl">{{ $slot }}</div>
</details>