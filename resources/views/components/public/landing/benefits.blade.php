<section id="benefits" class="landing-section grid gap-10 lg:grid-cols-2 lg:gap-20">
 <div><p class="section-eyebrow">Gestão com perspectiva</p><h2 class="section-title">Mais organização, produtividade e controle para sua empresa.</h2><p class="mt-5 leading-8 text-muted">Quando as informações estão conectadas, fica mais fácil entender o que precisa de atenção e conduzir o próximo passo.</p><x-buttons.button href="#features" variant="secondary" class="mt-7">Veja como funciona</x-buttons.button></div>
 <ul class="grid gap-4 sm:grid-cols-2">
  @foreach(['Centralização das informações', 'Acompanhamento de cada atendimento', 'Melhor organização da equipe técnica', 'Histórico completo dos serviços', 'Mais transparência para os clientes', 'Facilidade na gestão administrativa'] as $benefit)
   <li class="flex items-start gap-3 rounded-xl border border-secondary bg-surface/50 p-5"><x-public.landing.icon name="check" class="mt-0.5 size-5 shrink-0 text-blue-400" /><span class="text-sm leading-6">{{ $benefit }}</span></li>
  @endforeach
 </ul>
</section>