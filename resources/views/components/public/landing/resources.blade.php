<section id="resources" class="landing-section">
 <div class="mb-9 max-w-2xl"><p class="section-eyebrow">Uma base para toda a operação</p><h2 class="section-title">Menos informação espalhada.<br>Mais clareza para trabalhar.</h2><p class="mt-4 leading-7 text-muted">Do primeiro atendimento à visão gerencial, cada etapa encontra seu lugar.</p></div>
 <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
  @foreach([
   ['clipboard', 'Gestão de ordens de serviço', 'Organize cada atendimento, seus detalhes e as etapas da execução.'],
   ['users', 'Cadastro de clientes', 'Reúna contatos e informações para um atendimento mais próximo.'],
   ['device', 'Controle de equipamentos', 'Conecte cada equipamento ao cliente e ao seu histórico de serviços.'],
   ['tool', 'Gestão de técnicos', 'Distribua responsabilidades e acompanhe o trabalho da equipe.'],
   ['wallet', 'Controle financeiro', 'Tenha uma visão organizada dos valores envolvidos nos serviços.'],
   ['box', 'Estoque de produtos e peças', 'Mantenha peças e produtos no contexto da sua operação.'],
   ['chart', 'Relatórios gerenciais', 'Transforme os registros do dia a dia em informações para decidir.'],
   ['portal', 'Portal do cliente', 'Ofereça um espaço dedicado ao acompanhamento dos atendimentos.'],
  ] as [$icon, $title, $description])
   <x-cards.card class="transition-colors hover:border-accent/40">
    <x-public.landing.icon :name="$icon" class="mb-5 size-10 rounded-xl bg-accent/10 p-2 text-blue-400" />
    <h3 class="text-base font-semibold">{{ $title }}</h3><p class="mt-3 text-sm leading-6 text-muted">{{ $description }}</p>
   </x-cards.card>
  @endforeach
 </div>
</section>