@extends('admin.equipments.layout')
@php($title='Categorias de equipamentos | Controle de Serviços')
@section('equipment-content')
 <div class="mb-7 flex flex-wrap items-center justify-between gap-4"><div><h1 class="text-3xl font-semibold">Categorias de equipamentos</h1><p class="mt-2 text-sm text-muted">Eletrodomésticos, eletrônicos e equipamentos em geral.</p></div>@can('create',\App\Models\EquipmentCategory::class)<x-buttons.button :href="route('admin.equipment-categories.create')">Cadastrar categoria</x-buttons.button>@endcan</div>
 <form method="GET" class="mb-6 rounded-2xl border border-secondary bg-surface p-5">
  <div class="grid gap-4 md:grid-cols-2">
   <x-forms.field id="category-name-search" label="Pesquisar categoria"><x-forms.input id="category-name-search" name="search" :value="$filters['search'] ?? ''" maxlength="100" /></x-forms.field>
   <x-forms.select-field name="status" label="Status" :value="$filters['status'] ?? ''" :options="[''=>'Todos'] + collect(\App\Enums\EquipmentStatus::cases())->mapWithKeys(fn($value)=>[$value->value=>$value->label()])->all()" />
  </div>
  <div class="mt-4 flex gap-3"><x-buttons.button type="submit">Pesquisar</x-buttons.button><x-buttons.button variant="secondary" :href="route('admin.equipment-categories.index')">Limpar filtros</x-buttons.button></div>
 </form>
 @if($categories->isEmpty())<x-cards.card title="Nenhuma categoria encontrada" description="Ajuste a pesquisa ou cadastre uma categoria, se seu perfil permitir." />
 @else
 <x-tables.table caption="Categorias de equipamentos">
  <x-slot:head><tr><th scope="col">Categoria</th><th scope="col">Identificador</th><th scope="col">Equipamentos</th><th scope="col">Status</th><th scope="col">Ações</th></tr></x-slot:head>
  @foreach($categories as $category)
   <tr><td><span class="flex items-center gap-3"><x-public.landing.icon :name="$category->icon" class="size-5 shrink-0 text-blue-300" />{{ $category->name }}</span></td><td class="text-muted">{{ $category->slug }}</td><td>{{ $category->equipments_count }}</td><td><x-admin.equipments.status :status="$category->status" /></td><td>@can('update',$category)<x-buttons.button variant="secondary" :href="route('admin.equipment-categories.edit',$category)">Editar</x-buttons.button>@else<span class="text-sm text-muted">Consulta</span>@endcan</td></tr>
  @endforeach
 </x-tables.table>
 <div class="mt-6">{{ $categories->links('components.navigation.pagination',['resourceLabel'=>'categorias']) }}</div>
 @endif
@endsection
