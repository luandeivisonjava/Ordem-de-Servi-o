@extends('admin.customers.layout')
@php($title = 'Clientes | Controle de Serviços')
@section('customer-content')
 <div class="mb-7 flex flex-wrap items-center justify-between gap-4">
  <div><p class="mb-2 text-sm text-blue-300">Relacionamento com o cliente</p><h1 class="text-3xl font-semibold tracking-tight">Clientes</h1><p class="mt-2 text-sm text-muted">Cadastros comerciais e contatos da sua empresa.</p></div>
  @can('create', \App\Models\Customer::class)<x-buttons.button :href="route('admin.customers.create')">Cadastrar cliente</x-buttons.button>@endcan
 </div>
 <x-admin.customers.filters :filters="$filters" />
 @if($customers->isEmpty())
 <x-cards.card title="Nenhum cliente encontrado" description="Não há clientes para os filtros selecionados.">
  <p class="text-sm text-muted">Ajuste a pesquisa ou cadastre um cliente, se seu perfil permitir.</p>
 </x-cards.card>
 @else
 <p class="mb-3 text-sm text-muted">{{ $customers->total() }} {{ $customers->total() === 1 ? 'cliente encontrado' : 'clientes encontrados' }}</p>
 <x-tables.table caption="Lista de clientes">
  <x-slot:head><tr><th scope="col">Cliente</th><th scope="col">CPF/CNPJ</th><th scope="col">Contatos</th><th scope="col">Tipo</th><th scope="col">Status</th><th scope="col">Cadastro</th><th scope="col">Ações</th></tr></x-slot:head>
  @foreach($customers as $customer)
  <tr>
   <td class="min-w-44 font-medium"><a href="{{ route('admin.customers.show', $customer) }}" class="hover:text-blue-300">{{ $customer->name }}</a></td>
   <td class="whitespace-nowrap text-muted">{{ $customer->document ?: 'Não informado' }}</td>
   <td class="min-w-48 text-sm"><span class="block break-all">{{ $customer->email ?: 'E-mail não informado' }}</span><span class="mt-1 block text-muted">{{ $customer->phone ?: 'Telefone não informado' }}</span></td>
   <td class="whitespace-nowrap">{{ $customer->type->label() }}</td>
   <td><x-admin.customers.status :status="$customer->status" /></td>
   <td class="whitespace-nowrap text-muted">{{ $customer->created_at?->format('d/m/Y') }}</td>
   <td><div class="flex gap-2"><x-buttons.button variant="secondary" :href="route('admin.customers.show', $customer)" :aria-label="'Ver detalhes de '.$customer->name">Ver</x-buttons.button>@can('update', $customer)<x-buttons.button variant="secondary" :href="route('admin.customers.edit', $customer)" :aria-label="'Editar '.$customer->name">Editar</x-buttons.button>@endcan</div></td>
  </tr>
  @endforeach
 </x-tables.table>
 <div class="mt-6">{{ $customers->links('components.admin.customers.pagination') }}</div>
 @endif
@endsection
