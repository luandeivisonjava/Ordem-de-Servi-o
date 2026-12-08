@extends('admin.equipments.layout')
@php($title='Detalhes do equipamento | Controle de Serviços')
@section('equipment-content')
 <a href="{{ route('admin.equipments.index') }}" class="text-sm text-blue-300">Equipamentos</a>
 <div class="mb-8 mt-4 flex flex-wrap items-start justify-between gap-4"><div><h1 class="break-words text-3xl font-semibold">{{ $equipment->name }}</h1><div class="mt-3"><x-admin.equipments.status :status="$equipment->status" /></div></div>@can('update',$equipment)<x-buttons.button :href="route('admin.equipments.edit',$equipment)">Editar equipamento</x-buttons.button>@endcan</div>
 <div class="grid gap-6 lg:grid-cols-2">
  <x-cards.card title="Identificação"><dl class="grid gap-5 sm:grid-cols-2">
   <div><dt class="text-sm text-muted">Cliente proprietário</dt><dd class="mt-1 text-sm"><a href="{{ route('admin.customers.show',$equipment->customer) }}" class="text-blue-300">{{ $equipment->customer->name }}</a></dd></div>
   <x-admin.customers.detail label="Categoria" :value="$equipment->category->name.($equipment->category->status->value === 'inactive' ? ' (inativa)' : '')" />
   @foreach(['brand'=>'Marca','model'=>'Modelo','serial_number'=>'Número de série','asset_tag'=>'Patrimônio','color'=>'Cor'] as $field=>$label)
   <x-admin.customers.detail :label="$label" :value="$equipment->getAttribute($field)" />
   @endforeach
   <x-admin.customers.detail label="Cadastro" :value="$equipment->created_at?->format('d/m/Y H:i')" />
   <x-admin.customers.detail label="Aquisição" :value="$equipment->purchase_date?->format('d/m/Y')" />
  </dl></x-cards.card>
  <x-cards.card title="Características técnicas"><dl class="grid gap-5 sm:grid-cols-2">
   <x-admin.customers.detail label="Voltagem" :value="$equipment->voltage?->label()" />
   <x-admin.customers.detail label="Capacidade" :value="$equipment->capacity ? $equipment->capacity.' '.(\App\Support\EquipmentFields::capacityUnits()[$equipment->capacity_unit] ?? '') : null" />
   <x-admin.customers.detail label="Potência" :value="$equipment->power ? $equipment->power.' W' : null" />
   <x-admin.customers.detail label="Tamanho de tela" :value="$equipment->screen_size ? $equipment->screen_size.' polegadas' : null" />
   @foreach($equipment->technical_specifications ?? [] as $spec)
    <x-admin.customers.detail :label="$spec['name']" :value="$spec['value']" />
   @endforeach
  </dl></x-cards.card>
  @foreach(['description'=>'Descrição','accessories'=>'Acessórios entregues','condition_notes'=>'Estado do equipamento'] as $field=>$label)
  <x-cards.card :title="$label"><p class="whitespace-pre-wrap break-words text-sm leading-6 text-muted">{{ $equipment->getAttribute($field) ?: 'Não informado.' }}</p></x-cards.card>
  @endforeach
 </div>
 <div class="mt-6"><x-cards.card title="Histórico de ordens de serviço" description="Nenhuma ordem de serviço vinculada."><p class="text-sm text-muted">O histórico de manutenções e os registros de recebimento serão disponibilizados em uma próxima etapa.</p></x-cards.card></div>
 <div class="mt-6"><x-admin.equipments.ownership-timeline :histories="$ownershipHistories" /></div>
@endsection
