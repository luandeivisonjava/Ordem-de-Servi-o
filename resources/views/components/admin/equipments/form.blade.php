@props(['equipment', 'customers', 'categories', 'selectedCustomer', 'selectedCategory', 'editing' => false])
<x-admin.equipments.option-search :action="$editing ? route('admin.equipments.edit',$equipment) : route('admin.equipments.create')" :selected-customer="$selectedCustomer" />
<form method="POST" action="{{ $editing ? route('admin.equipments.update',$equipment) : route('admin.equipments.store') }}" class="space-y-6" data-equipment-form>
 @csrf
 @if($editing) @method('PUT') @endif
 @if($errors->any())<x-alerts.alert variant="danger">Não foi possível salvar. Revise os campos indicados.</x-alerts.alert>@endif
 <x-cards.card title="Identificação" description="O equipamento pertence a um cliente e a uma categoria.">
  <div class="grid gap-5 md:grid-cols-2">
   <x-admin.equipments.lookup name="customer_id" label="Cliente proprietário" kind="customers" :options="$customers" :selected="$selectedCustomer" :required="true" :locked="$editing && !auth()->user()->can('transfer',$equipment)" />
   <x-admin.equipments.lookup name="equipment_category_id" label="Categoria" kind="categories" :options="$categories" :selected="$selectedCategory" :required="true" />
   <x-forms.model-field :record="$equipment" name="name" label="Nome do equipamento" :required="true" maxlength="255" placeholder="Ex.: geladeira da cozinha" />
   <x-forms.model-field :record="$equipment" name="brand" label="Marca" maxlength="100" />
   <x-forms.model-field :record="$equipment" name="model" label="Modelo" maxlength="100" />
   <x-forms.model-field :record="$equipment" name="serial_number" label="Número de série" maxlength="100" hint="Opcional. Não pode se repetir para o mesmo cliente." />
   <x-forms.model-field :record="$equipment" name="asset_tag" label="Identificação patrimonial" maxlength="100" />
  </div>
  @if($editing)
   @can('transfer',$equipment)
   <label class="mt-5 flex items-start gap-3 text-sm leading-6"><input type="checkbox" name="transfer_confirmed" value="1" @checked(old('transfer_confirmed')) class="mt-1 size-4 shrink-0 accent-accent">Confirmo a transferência para o novo cliente selecionado. Selecione um cliente diferente do atual. Essa ação não transfere uma conta de acesso.</label>
   <div class="mt-4"><x-forms.model-field :record="$equipment" name="transfer_notes" label="Observação da transferência" maxlength="5000" /></div>
   @error('transfer_confirmed')<p class="mt-2 text-sm text-red-300">{{ $message }}</p>@enderror
   @else
   <p class="mt-5 text-sm text-muted">O proprietário só pode ser alterado pelo administrador.</p>
   @endcan
  @endif
 </x-cards.card>
 <x-cards.card title="Características técnicas" description="Todos os campos desta seção são opcionais. Use os que se aplicam ao equipamento.">
  <p data-category-hint class="mb-5 text-sm text-blue-300">Capacidade: use kg para lavadoras, litros para refrigeradores e BTU para ar-condicionado. TVs podem informar tamanho de tela.</p>
  <div class="grid gap-5 md:grid-cols-2 lg:grid-cols-3">
   <x-forms.select-field name="voltage" label="Voltagem" :value="$equipment->voltage" :options="[''=>'Não informado'] + collect(\App\Enums\EquipmentVoltage::cases())->mapWithKeys(fn($value)=>[$value->value=>$value->label()])->all()" />
   <x-forms.model-field :record="$equipment" name="capacity" label="Capacidade" type="number" step="0.001" min="0.001" max="999999999.999" />
   <x-forms.select-field name="capacity_unit" label="Unidade de capacidade" :value="$equipment->capacity_unit" :options="[''=>'Selecione, se houver capacidade'] + \App\Support\EquipmentFields::capacityUnits()" />
   <x-forms.model-field :record="$equipment" name="power" label="Potência (W)" type="number" step="0.01" min="0.01" max="9999999999.99" />
   <x-forms.model-field :record="$equipment" name="screen_size" label="Tamanho da tela (polegadas)" type="number" step="0.01" min="0.01" max="9999.99" />
   <x-forms.model-field :record="$equipment" name="color" label="Cor" maxlength="80" />
  </div>
  <div class="mt-6 border-t border-secondary pt-5"><x-admin.equipments.specifications :equipment="$equipment" /></div>
 </x-cards.card>
 <x-cards.card title="Informações complementares">
  <div class="grid gap-5 md:grid-cols-2">
   <x-forms.model-field :record="$equipment" name="description" label="Descrição" :multiline="true" maxlength="5000" />
   <x-forms.model-field :record="$equipment" name="accessories" label="Acessórios entregues" :multiline="true" maxlength="5000" />
   <x-forms.model-field :record="$equipment" name="condition_notes" label="Observações sobre o estado do equipamento" :multiline="true" maxlength="5000" />
   <div class="space-y-5">
    <x-forms.model-field :record="$equipment" name="purchase_date" label="Data de aquisição" type="date" :value="$equipment->purchase_date?->format('Y-m-d')" :max="now()->format('Y-m-d')" />
    <x-forms.select-field name="status" label="Status" :value="$equipment->status" :options="collect(\App\Enums\EquipmentStatus::cases())->mapWithKeys(fn($value)=>[$value->value=>$value->label()])->all()" :required="true" />
   </div>
  </div>
 </x-cards.card>
 <div class="flex flex-wrap gap-3"><x-buttons.button type="submit">Salvar equipamento</x-buttons.button><x-buttons.button variant="secondary" :href="$editing ? route('admin.equipments.show',$equipment) : route('admin.equipments.index')">Cancelar</x-buttons.button></div>
</form>
