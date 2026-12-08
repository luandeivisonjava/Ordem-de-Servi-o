@props(['customer', 'action', 'editing' => false])
<form method="POST" action="{{ $action }}" class="space-y-6">
 @csrf
 @if($editing) @method('PUT') @endif
 @if($errors->any())
 <x-alerts.alert variant="danger"><p class="font-medium">Não foi possível salvar. Revise os campos indicados.</p>
 @foreach(['user_id', 'role'] as $protectedField) @error($protectedField)<p>{{ $message }}</p>@enderror @endforeach
 </x-alerts.alert>
 @endif
 <x-cards.card title="Dados principais" description="Dados comerciais do cliente, independentes da conta de acesso.">
  <div class="grid gap-5 md:grid-cols-2">
   <x-admin.customers.select-field name="type" label="Tipo de cliente" :value="$customer->type" :options="collect(\App\Enums\CustomerType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->all()" :required="true" />
   <x-admin.customers.field :customer="$customer" name="name" label="Nome completo ou razão social" :required="true" minlength="3" maxlength="255" autocomplete="name" />
   <x-admin.customers.field :customer="$customer" name="document" label="CPF ou CNPJ" :required="true" maxlength="18" autocomplete="off" />
   <x-admin.customers.field :customer="$customer" name="email" label="E-mail de contato" type="email" maxlength="255" autocomplete="email" />
   <x-admin.customers.field :customer="$customer" name="phone" label="Telefone com DDD" type="tel" maxlength="20" autocomplete="tel-national" />
   <x-admin.customers.field :customer="$customer" name="whatsapp" label="WhatsApp com DDD" type="tel" maxlength="20" />
  </div>
 </x-cards.card>
 <x-cards.card title="Endereço" description="Preenchimento opcional.">
  <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
   <x-admin.customers.field :customer="$customer" name="zip_code" label="CEP" maxlength="9" autocomplete="postal-code" />
   <x-admin.customers.field :customer="$customer" name="address" label="Endereço" maxlength="255" autocomplete="address-line1" />
   <x-admin.customers.field :customer="$customer" name="address_number" label="Número" maxlength="30" />
   <x-admin.customers.field :customer="$customer" name="complement" label="Complemento" maxlength="100" autocomplete="address-line2" />
   <x-admin.customers.field :customer="$customer" name="neighborhood" label="Bairro" maxlength="100" />
   <x-admin.customers.field :customer="$customer" name="city" label="Cidade" maxlength="100" autocomplete="address-level2" />
   <x-admin.customers.select-field name="state" label="Estado" :value="$customer->state" :options="['' => 'Selecione (opcional)'] + \App\Support\CustomerData::states()" />
  </div>
 </x-cards.card>
 <x-cards.card title="Informações adicionais">
  <div class="space-y-5">
   <x-admin.customers.select-field name="status" label="Status" :value="$customer->status" :options="collect(\App\Enums\CustomerStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()" :required="true" />
   <x-admin.customers.field :customer="$customer" name="notes" label="Observações" :multiline="true" maxlength="5000" />
  </div>
 </x-cards.card>
 <p class="text-sm leading-6 text-muted">Este formulário não cria, troca ou altera credenciais de acesso. A inativação é comercial e não bloqueia o login de uma conta vinculada.</p>
 <div class="flex flex-wrap gap-3">
  <x-buttons.button type="submit">{{ $editing ? 'Salvar alterações' : 'Cadastrar cliente' }}</x-buttons.button>
  <x-buttons.button variant="secondary" :href="$editing ? route('admin.customers.show', $customer) : route('admin.customers.index')">Cancelar</x-buttons.button>
 </div>
</form>
