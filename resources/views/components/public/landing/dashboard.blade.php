<figure class="relative overflow-hidden rounded-2xl border border-secondary bg-surface shadow-2xl shadow-black/30">
 <figcaption class="flex flex-wrap items-center justify-between gap-2 border-b border-secondary px-5 py-4">
  <span class="flex items-center gap-2 text-sm font-semibold"><x-public.landing.icon name="grid" class="size-4 text-blue-400" /> Visão da operação</span>
  <span class="text-xs text-muted">Prévia ilustrativa · dados de exemplo</span>
 </figcaption>
 <div class="space-y-5 p-4 sm:p-5">
  <div class="flex items-center justify-between gap-2"><div><p class="text-xs text-muted">PAINEL DE SERVIÇOS</p><p class="mt-1 font-semibold">Tudo em um só lugar</p></div><x-badges.badge variant="neutral">Visão geral</x-badges.badge></div>
  <div class="grid grid-cols-2 gap-3">
   @foreach([['Abertas', '12', 'text-blue-300'], ['Em andamento', '08', 'text-amber-200'], ['Concluídas', '34', 'text-emerald-200'], ['Clientes cadastrados', '128', 'text-content']] as [$label, $value, $color])
    <div class="rounded-xl border border-secondary bg-canvas/70 p-3"><p class="text-xs text-muted">{{ $label }}</p><p class="mt-2 text-2xl font-semibold {{ $color }}">{{ $value }}</p></div>
   @endforeach
  </div>
  <div class="overflow-x-auto rounded-xl border border-secondary">
   <table class="w-full text-left text-xs">
    <caption class="bg-canvas/40 px-3 py-3 text-left text-sm font-medium">Ordens recentes</caption>
    <thead class="text-muted"><tr><th scope="col" class="px-3 py-2 font-normal">Ordem / equipamento</th><th scope="col" class="px-3 py-2 font-normal">Situação</th></tr></thead>
    <tbody>
     @foreach([['#1048', 'Notebook · revisão', 'Em análise', 'info'], ['#1047', 'Impressora · manutenção', 'Em execução', 'warning'], ['#1046', 'Desktop · diagnóstico', 'Concluída', 'success']] as [$number, $equipment, $status, $variant])
      <tr class="border-t border-secondary"><td class="px-3 py-3"><span class="font-medium">{{ $number }}</span><span class="mt-1 block text-muted">{{ $equipment }}</span></td><td class="px-3 py-3"><x-badges.badge :variant="$variant">{{ $status }}</x-badges.badge></td></tr>
     @endforeach
    </tbody>
   </table>
  </div>
  <div class="rounded-xl border border-secondary bg-canvas/50 p-3">
   <div class="flex justify-between gap-3 text-xs"><span class="text-muted">Entregas no prazo · exemplo</span><span class="text-emerald-200">92%</span></div>
   <meter min="0" max="100" value="92" class="mt-3 block h-2 w-full" aria-label="Entregas no prazo no exemplo">92%</meter>
  </div>
 </div>
</figure>