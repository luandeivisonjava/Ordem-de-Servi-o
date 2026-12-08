@props(['equipments', 'showCustomer' => true])
<x-tables.table caption="Equipamentos cadastrados">
 <x-slot:head><tr><th scope="col">Equipamento / categoria</th><th scope="col">Marca / modelo</th><th scope="col">Série</th>@if($showCustomer)<th scope="col">Cliente</th>@endif<th scope="col">Voltagem</th><th scope="col">Status</th><th scope="col">Cadastro</th><th scope="col">Ações</th></tr></x-slot:head>
 @foreach($equipments as $equipment)
 <tr>
  <td class="min-w-48"><div class="flex items-start gap-3"><x-public.landing.icon :name="$equipment->category->icon" class="mt-1 size-5 shrink-0 text-blue-300" /><div><a href="{{ route('admin.equipments.show',$equipment) }}" class="font-medium hover:text-blue-300">{{ $equipment->name }}</a><span class="mt-1 block text-xs text-muted">{{ $equipment->category->name }}</span></div></div></td>
  <td class="min-w-36"><span class="block">{{ $equipment->brand ?: 'Não informada' }}</span><span class="mt-1 block text-xs text-muted">{{ $equipment->model ?: 'Modelo não informado' }}</span></td>
  <td class="break-all">{{ $equipment->serial_number ?? 'Não informada' }}</td>
  @if($showCustomer)<td class="min-w-36"><a class="text-blue-300" href="{{ route('admin.customers.show',$equipment->customer) }}">{{ $equipment->customer->name }}</a></td>@endif
  <td class="whitespace-nowrap">{{ $equipment->voltage?->label() ?: 'Não informada' }}</td>
  <td><x-admin.equipments.status :status="$equipment->status" /></td>
  <td class="whitespace-nowrap text-muted">{{ $equipment->created_at?->format('d/m/Y') }}</td>
  <td><div class="flex gap-2"><x-buttons.button variant="secondary" :href="route('admin.equipments.show',$equipment)" :aria-label="'Ver '.$equipment->name">Ver</x-buttons.button>@can('update',$equipment)<x-buttons.button variant="secondary" :href="route('admin.equipments.edit',$equipment)" :aria-label="'Editar '.$equipment->name">Editar</x-buttons.button>@endcan</div></td>
 </tr>
 @endforeach
</x-tables.table>
