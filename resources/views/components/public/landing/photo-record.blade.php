<section class="landing-section grid items-center gap-10 lg:grid-cols-2 lg:gap-16" aria-labelledby="photo-title">
 <figure class="rounded-2xl border border-secondary bg-surface p-5 sm:p-7">
  <figcaption class="flex flex-wrap items-center justify-between gap-3"><span class="flex items-center gap-2 text-sm font-semibold"><x-public.landing.icon name="camera" class="size-5 text-blue-400" /> Registro de recebimento</span><x-badges.badge variant="neutral">Prévia visual</x-badges.badge></figcaption>
  <div class="my-5 flex items-center gap-3 rounded-xl bg-canvas p-4"><x-public.landing.icon name="device" class="size-8 text-muted" /><div><p class="text-sm font-medium">Notebook · OS #1048</p><p class="mt-1 text-xs text-muted">Exemplo de documentação do equipamento</p></div></div>
  <div class="grid grid-cols-3 gap-3">
   @foreach(['Visão geral', 'Parte frontal', 'Parte traseira', 'Conectores', 'Detalhes'] as $label)
    <div class="flex aspect-square flex-col items-center justify-center gap-3 rounded-xl border border-secondary bg-canvas/60 p-2"><x-public.landing.icon :name="$loop->first ? 'device' : 'camera'" class="size-8 text-blue-400/70" /><span class="text-center text-xs text-muted">{{ $label }}</span></div>
   @endforeach
   <div class="flex aspect-square flex-col items-center justify-center gap-2 rounded-xl border border-dashed border-accent/40 bg-accent/5 p-2 text-center"><span class="text-2xl text-blue-300">5</span><span class="text-xs text-muted">registros no exemplo</span></div>
  </div>
  <p class="mt-4 text-xs leading-5 text-muted">Ilustração do recurso. Não utiliza câmera, fotos reais ou upload.</p>
 </figure>
 <div><p class="section-eyebrow">Cuidado que fica registrado</p><h2 id="photo-title" class="section-title">Cada equipamento tem uma história. Registre cada detalhe.</h2><p class="mt-5 leading-8 text-muted">Documente visualmente as condições em que o equipamento chegou à assistência técnica, mantendo um histórico fotográfico vinculado à ordem de serviço.</p>
 <ul class="mt-6 space-y-4">
 @foreach(['Registro de pelo menos cinco fotos no recebimento.', 'Possibilidade de utilizar a câmera do dispositivo.', 'Imagens associadas à ordem de serviço.', 'Consulta posterior ao histórico fotográfico.'] as $item)
 <li class="flex items-start gap-3 text-sm leading-6"><x-public.landing.icon name="check" class="mt-0.5 size-5 shrink-0 text-blue-400" />{{ $item }}</li>
 @endforeach
 </ul></div>
</section>