@props(['action', 'selectedCustomer' => null, 'filterMode' => false, 'filters' => []])
<form method="GET" action="{{ $action }}" data-equipment-search data-customer-url="{{ route('admin.equipment-options.customers') }}" data-category-url="{{ route('admin.equipment-options.categories') }}" class="mb-6 rounded-2xl border border-secondary bg-surface p-5">
 @if($selectedCustomer)<input type="hidden" name="customer_id" value="{{ $selectedCustomer->id }}">@endif
 <p class="mb-4 text-sm leading-6 text-muted">Pesquise para localizar clientes e categorias. São exibidas até 20 opções por pesquisa.</p>
 <div class="grid gap-4 md:grid-cols-2">
  <x-forms.field id="equipment-customer-search" label="Pesquisar cliente" :error="$errors->first('customer_search')">
   <x-forms.input id="equipment-customer-search" name="customer_search" :value="request('customer_search')" maxlength="100" placeholder="Nome ou CPF/CNPJ" />
  </x-forms.field>
  <x-forms.field id="equipment-category-search" label="Pesquisar categoria" :error="$errors->first('category_search')">
   <x-forms.input id="equipment-category-search" name="category_search" :value="request('category_search')" maxlength="100" placeholder="Ex.: geladeira, televisão, industrial" />
  </x-forms.field>
 </div>
 <div class="mt-4 flex flex-wrap items-center gap-3"><x-buttons.button type="submit" variant="secondary">Pesquisar opções</x-buttons.button><p role="status" data-lookup-feedback class="text-sm text-muted"></p></div>
 <noscript><p class="mt-3 text-sm text-muted">Sem JavaScript, pesquise antes de preencher os demais campos. A pesquisa recarrega esta página.</p></noscript>
</form>
