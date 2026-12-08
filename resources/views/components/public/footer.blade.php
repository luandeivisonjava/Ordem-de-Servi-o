@props(['expanded' => false])
@if($expanded)
<footer class="border-t border-secondary bg-surface">
 <div class="page-container grid gap-10 py-12 md:grid-cols-[2fr_1fr_1fr]">
  <div><x-navigation.brand /><p class="mt-4 max-w-sm text-sm leading-7 text-muted">Uma plataforma para conectar atendimentos, equipamentos e pessoas na gestão de serviços de manutenção.</p></div>
  <nav aria-label="Navegação do rodapé"><h2 class="mb-4 text-sm font-semibold">Explore</h2><ul class="space-y-3 text-sm text-muted"><li><a href="#home" class="hover:text-content">Início</a></li><li><a href="#resources" class="hover:text-content">Recursos</a></li><li><a href="#benefits" class="hover:text-content">Benefícios</a></li><li><a href="#features" class="hover:text-content">Funcionalidades</a></li></ul></nav>
  <div><h2 class="mb-4 text-sm font-semibold">Controle de Serviços</h2><p class="text-sm leading-6 text-muted">Gestão de manutenção e ordens de serviço.</p><button type="button" data-dialog-open="login-modal" class="mt-4 text-sm text-blue-300 hover:text-blue-200">Acessar minha conta</button><p class="mt-3 text-xs leading-5 text-muted">Seu espaço para acompanhar os serviços.</p></div>
 </div>
 <div class="page-container border-t border-secondary py-5 text-xs text-muted">&copy; {{ date('Y') }} Controle de Serviços. Todos os direitos reservados.</div>
</footer>
@else
 <x-navigation.footer context="Gestão de manutenção e serviços" />
@endif
