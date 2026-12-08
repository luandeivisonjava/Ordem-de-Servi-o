<form method="POST" action="{{ route('login.store') }}" class="space-y-5">
 @csrf
 <x-auth.input-field id="login-email" name="email" label="E-mail" type="email" autocomplete="email" bag="login" maxlength="255" />
 <x-auth.input-field id="login-password" name="password" label="Senha" type="password" autocomplete="current-password" bag="login" maxlength="128" />
 <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
  <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" @checked(old('remember')) class="size-4 accent-accent">Lembrar acesso</label>
  <a href="{{ route('password.request') }}" class="text-blue-300 hover:text-blue-200">Esqueci minha senha</a>
 </div>
 <x-buttons.button type="submit" class="w-full">Entrar</x-buttons.button>
 <p class="text-center text-sm text-muted">Ainda não tem conta? <a href="{{ route('register') }}" class="font-medium text-blue-300 hover:text-blue-200">Criar conta</a></p>
</form>
