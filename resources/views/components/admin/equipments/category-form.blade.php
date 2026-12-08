@props(['category','editing'=>false])
<form method="POST" action="{{ $editing ? route('admin.equipment-categories.update',$category) : route('admin.equipment-categories.store') }}" class="space-y-6">
 @csrf
 @if($editing) @method('PUT') @endif
 @if($errors->any())<x-alerts.alert variant="danger">Revise os campos indicados. {{ $errors->first('name_key') }}</x-alerts.alert>@endif
 <x-cards.card title="Dados da categoria" description="Categorias são dinâmicas e podem atender qualquer tipo de equipamento.">
  <div class="grid gap-5 md:grid-cols-2">
   <x-forms.model-field :record="$category" name="name" label="Nome" :required="true" maxlength="120" />
   <x-forms.model-field :record="$category" name="slug" label="Identificador" maxlength="160" hint="Se vazio, será gerado a partir do nome. Deve ser único." />
   <x-forms.select-field name="icon" label="Ícone" :value="$category->icon" :options="\App\Support\EquipmentFields::icons()" :required="true" />
   <x-forms.select-field name="status" label="Status" :value="$category->status" :options="collect(\App\Enums\EquipmentStatus::cases())->mapWithKeys(fn($value)=>[$value->value=>$value->label()])->all()" :required="true" />
   <x-forms.select-field name="capacity_unit" label="Unidade de capacidade sugerida" :value="$category->capacity_unit" :options="[''=>'Sem sugestão'] + \App\Support\EquipmentFields::capacityUnits()" />
   <x-forms.model-field :record="$category" name="description" label="Descrição" :multiline="true" maxlength="2000" />
  </div>
 </x-cards.card>
 <p class="text-sm leading-6 text-muted">A inativação impede novas seleções, mas preserva os equipamentos já vinculados. Não há exclusão de categorias.</p>
 <div class="flex gap-3"><x-buttons.button type="submit">Salvar categoria</x-buttons.button><x-buttons.button variant="secondary" :href="route('admin.equipment-categories.index')">Cancelar</x-buttons.button></div>
</form>
