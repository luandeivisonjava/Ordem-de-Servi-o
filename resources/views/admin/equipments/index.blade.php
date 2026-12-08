@extends('admin.equipments.layout')
@php($title='Equipamentos | Controle de Serviços')
@section('equipment-content')
 <div class="mb-7 flex flex-wrap items-center justify-between gap-4"><div><p class="mb-2 text-sm text-blue-300">Identificação e características</p><h1 class="text-3xl font-semibold">Equipamentos</h1><p class="mt-2 text-sm text-muted">Uma visão dos equipamentos atendidos pela sua empresa.</p></div>@can('create',\App\Models\Equipment::class)<x-buttons.button :href="route('admin.equipments.create')">Cadastrar equipamento</x-buttons.button>@endcan</div>
 <form method="GET" class="mb-6 rounded-2xl border border-secondary bg-surface p-5" data-equipment-filters data-customer-url="{{ route('admin.equipment-options.customers') }}" data-category-url="{{ route('admin.equipment-options.categories',['include_inactive'=>1]) }}">
  <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
   <x-forms.field id="equipment-search" label="Pesquisar" :error="$errors->first('search')"><x-forms.input id="equipment-search" name="search" :value="$filters['search'] ?? ''" maxlength="100" placeholder="Nome, marca, modelo ou série" /></x-forms.field>
   <x-forms.field id="customer-filter-text" label="Localizar cliente (nome ou documento)"><x-forms.input id="customer-filter-text" name="customer_search" :value="$filters['customer_search'] ?? ''" data-filter-search="customers" placeholder="Digite para pesquisar opções" maxlength="100" /></x-forms.field>
   <x-admin.equipments.lookup name="customer_id" label="Filtrar por cliente" kind="customers" :options="$customerOptions" :selected="$selectedCustomer" />
   <x-forms.field id="category-filter-text" label="Localizar categoria"><x-forms.input id="category-filter-text" name="category_search" :value="$filters['category_search'] ?? ''" data-filter-search="categories" placeholder="Digite para pesquisar opções" maxlength="100" /></x-forms.field>
   <x-admin.equipments.lookup name="equipment_category_id" label="Filtrar por categoria" kind="categories" :options="$categoryOptions" :selected="$selectedCategory" />
   <x-forms.select-field name="status" label="Status" :value="$filters['status'] ?? ''" :options="[''=>'Todos'] + collect(\App\Enums\EquipmentStatus::cases())->mapWithKeys(fn($value)=>[$value->value=>$value->label()])->all()" />
   <x-forms.select-field name="sort" label="Data de cadastro" :value="$filters['sort'] ?? 'newest'" :options="['newest'=>'Mais recentes primeiro','oldest'=>'Mais antigos primeiro']" />
  </div>
  @if($errors->any())<p class="mt-3 text-sm text-red-300">{{ $errors->first() }}</p>@endif
  <p data-lookup-feedback role="status" class="mt-3 text-sm text-muted">Os seletores exibem até 20 resultados por pesquisa.</p>
  <noscript><p class="mt-3 text-sm text-muted">Use Filtrar para pesquisar as opções, selecione o cliente ou categoria e aplique o filtro novamente.</p></noscript>
  <div class="mt-4 flex flex-wrap gap-3"><x-buttons.button type="submit">Filtrar</x-buttons.button><x-buttons.button variant="secondary" :href="route('admin.equipments.index')">Limpar filtros</x-buttons.button></div>
 </form>
 @if($equipments->isEmpty())
 <x-cards.card title="Nenhum equipamento encontrado" description="Cadastre um equipamento ou ajuste os filtros, conforme seu perfil." />
 @else
 <p class="mb-3 text-sm text-muted">{{ $equipments->total() }} equipamento(s) encontrado(s)</p>
 <x-admin.equipments.table :equipments="$equipments" />
 <div class="mt-6">{{ $equipments->links('components.navigation.pagination',['resourceLabel'=>'equipamentos']) }}</div>
 @endif
@endsection
