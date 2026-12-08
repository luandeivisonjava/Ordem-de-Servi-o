@props(['filters'])
<form method="GET" action="{{ route('admin.customers.index') }}" class="mb-6 rounded-2xl border border-secondary bg-surface p-5">
 <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
  <x-forms.field id="customer-search" label="Pesquisar" :error="$errors->first('search')"><x-forms.input id="customer-search" name="search" :value="$filters['search'] ?? ''" maxlength="100" placeholder="Nome, CPF/CNPJ, e-mail ou telefone" /></x-forms.field>
  <x-admin.customers.select-field name="type" label="Tipo" :value="$filters['type'] ?? ''" :options="['' => 'Todos os tipos'] + collect(\App\Enums\CustomerType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->all()" />
  <x-admin.customers.select-field name="status" label="Status" :value="$filters['status'] ?? ''" :options="['' => 'Todos os status'] + collect(\App\Enums\CustomerStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all()" />
  <x-admin.customers.select-field name="sort" label="Cadastro" :value="$filters['sort'] ?? 'newest'" :options="['newest' => 'Mais recentes primeiro', 'oldest' => 'Mais antigos primeiro']" />
 </div>
 <div class="mt-5 flex flex-wrap gap-3"><x-buttons.button type="submit">Filtrar clientes</x-buttons.button><x-buttons.button variant="secondary" :href="route('admin.customers.index')">Limpar filtros</x-buttons.button></div>
</form>
