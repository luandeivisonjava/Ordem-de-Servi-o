<form method="POST" action="{{ route('register.store') }}" class="space-y-4">
 @csrf
 <x-auth.input-field id="register-name" name="name" label="Nome completo" autocomplete="name" bag="register" minlength="3" maxlength="255" />
 <x-auth.input-field id="register-document" name="document" label="CPF ou CNPJ" autocomplete="off" bag="register" maxlength="18" hint="Informe um CPF ou CNPJ válido, com ou sem formatação." />
 <x-auth.input-field id="register-phone" name="phone" label="Telefone" type="tel" autocomplete="tel-national" bag="register" maxlength="20" hint="Inclua o DDD. Exemplo: (11) 91234-5678." />
 <x-auth.input-field id="register-email" name="email" label="E-mail" type="email" autocomplete="email" bag="register" maxlength="255" />
 <x-auth.input-field id="register-password" name="password" label="Senha" type="password" autocomplete="new-password" bag="register" minlength="12" maxlength="72" :hint="\App\Support\PasswordPolicy::DESCRIPTION" />
 <x-auth.input-field id="register-password-confirmation" name="password_confirmation" label="Confirmar senha" type="password" autocomplete="new-password" bag="register" minlength="12" maxlength="72" />
 <x-buttons.button type="submit" class="w-full">Criar conta de cliente</x-buttons.button>
 <p class="text-center text-sm text-muted">Já tem conta? <a href="{{ route('login') }}" class="font-medium text-blue-300">Entrar</a></p>
</form>
