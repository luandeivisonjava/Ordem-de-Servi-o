<section id="home" class="relative grid items-center gap-12 py-16 lg:grid-cols-[1fr_1.1fr] lg:gap-14 lg:py-24">
 <div>
  <span class="inline-flex items-center gap-2 rounded-full border border-accent/30 bg-accent/10 px-3 py-1.5 text-sm text-blue-200"><x-public.landing.icon name="layers" class="size-4" /> Da entrada à entrega</span>
  <h1 class="mt-7 max-w-xl text-4xl font-semibold leading-[1.12] tracking-tight sm:text-5xl lg:text-[3.5rem]">Controle total das suas ordens de serviço <span class="text-blue-400">em um só lugar.</span></h1>
  <p class="mt-6 max-w-xl text-base leading-8 text-muted">Organize atendimentos, acompanhe equipamentos, gerencie equipes e mantenha seus clientes informados com uma plataforma desenvolvida para simplificar a gestão dos seus serviços.</p>
  <div class="mt-8 flex flex-wrap gap-3">
   <x-buttons.button data-dialog-open="register-modal">Começar agora</x-buttons.button>
   <x-buttons.button variant="secondary" href="#features">Conhecer funcionalidades</x-buttons.button>
  </div>
  <div class="mt-8 flex flex-wrap gap-x-5 gap-y-2 text-sm text-muted"><span>Ordens organizadas</span><span>Equipe conectada</span><span>Clientes informados</span></div>
 </div>
 <div class="relative min-w-0">
  <div aria-hidden="true" class="pointer-events-none absolute -inset-6 rounded-full bg-accent/10 blur-3xl"></div>
  <x-public.landing.dashboard />
 </div>
</section>