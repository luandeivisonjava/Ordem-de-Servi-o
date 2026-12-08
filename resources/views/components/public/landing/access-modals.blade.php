@guest
 <x-modals.modal id="login-modal" title="Bem-vindo de volta" :data-auto-open="$errors->login->any() ? 'true' : null">
  <p class="mb-6 text-sm leading-6 text-muted">Entre para acompanhar seus serviços.</p>
  <x-auth.login-form />
 </x-modals.modal>
 <x-modals.modal id="register-modal" title="Crie sua conta de cliente" :data-auto-open="$errors->register->any() ? 'true' : null">
  <p class="mb-6 text-sm leading-6 text-muted">Cadastro público exclusivo para clientes. Funcionários são cadastrados pela empresa.</p>
  <x-auth.register-form />
 </x-modals.modal>
@else
 <x-modals.modal id="login-modal" title="Você já está conectado">
  <x-buttons.button :href="route(auth()->user()->role->dashboardRoute())">Acessar minha área</x-buttons.button>
 </x-modals.modal>
 <x-modals.modal id="register-modal" title="Sua conta já está conectada">
  <p class="mb-4 text-sm text-muted">Para criar outra conta de cliente, encerre primeiro a sessão atual.</p>
  <x-auth.logout-form />
 </x-modals.modal>
@endguest
