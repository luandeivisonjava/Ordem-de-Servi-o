@extends('admin.customers.layout')
@php($title = 'Detalhes do cliente | Controle de Serviços')
@section('customer-content')
 <a href="{{ route('admin.customers.index') }}" class="text-sm text-blue-300">Clientes</a>
 <div class="mb-8 mt-4 flex flex-wrap items-start justify-between gap-4">
  <div><h1 class="break-words text-3xl font-semibold">{{ $customer->name }}</h1><div class="mt-3"><x-admin.customers.status :status="$customer->status" /></div></div>
  @can('update', $customer)<x-buttons.button :href="route('admin.customers.edit', $customer)">Editar cliente</x-buttons.button>@endcan
 </div>
 <div class="grid gap-6 lg:grid-cols-2">
  <x-cards.card title="Dados principais"><dl class="grid gap-5 sm:grid-cols-2">
   <x-admin.customers.detail label="Nome / razão social" :value="$customer->name" />
   <x-admin.customers.detail label="Tipo" :value="$customer->type->label()" />
   <x-admin.customers.detail label="CPF ou CNPJ" :value="$customer->document" />
   <x-admin.customers.detail label="Data de cadastro" :value="$customer->created_at?->format('d/m/Y H:i')" />
   <x-admin.customers.detail label="E-mail de contato" :value="$customer->email" />
   <x-admin.customers.detail label="Telefone" :value="$customer->phone" />
   <x-admin.customers.detail label="WhatsApp" :value="$customer->whatsapp" />
  </dl></x-cards.card>
  <x-cards.card title="Endereço"><dl class="grid gap-5 sm:grid-cols-2">
   @foreach(['zip_code' => 'CEP', 'address' => 'Endereço', 'address_number' => 'Número', 'complement' => 'Complemento', 'neighborhood' => 'Bairro', 'city' => 'Cidade', 'state' => 'Estado'] as $field => $label)
   <x-admin.customers.detail :label="$label" :value="$customer->getAttribute($field)" />
   @endforeach
  </dl></x-cards.card>
  <x-cards.card title="Conta de acesso">
   @if($customer->user)
    <p class="text-sm">Possui conta vinculada.</p><p class="mt-2 break-all text-sm text-muted">E-mail de acesso: {{ $customer->user->email }}</p>
   @else
    <p class="text-sm text-muted">Este cliente não possui conta de acesso vinculada.</p>
   @endif
   <p class="mt-4 text-xs leading-5 text-muted">O vínculo e as credenciais não podem ser alterados neste módulo.</p>
  </x-cards.card>
  <x-cards.card title="Observações"><p class="whitespace-pre-wrap break-words text-sm leading-6 text-muted">{{ $customer->notes ?: 'Nenhuma observação cadastrada.' }}</p></x-cards.card>
 </div>
 <x-admin.equipments.customer-section :customer="$customer" :equipments="$equipments" />
 <div class="mt-6"><x-cards.card title="Histórico de atendimentos" description="Área reservada para futuras ordens de serviço."><p class="text-sm text-muted">O histórico será disponibilizado em uma próxima etapa.</p></x-cards.card></div>
@endsection
