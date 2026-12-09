@props(['orders', 'portal' => false])
<div class="overflow-x-auto rounded-xl border border-secondary">
 <table class="w-full min-w-[760px] text-left text-sm">
  <thead class="bg-secondary text-muted"><tr>@foreach(['Ordem','Equipamento',...($portal ? [] : ['Cliente','Técnico']),'Abertura','Previsão','Status','Prioridade'] as $label)<th class="px-4 py-3 font-medium">{{ $label }}</th>@endforeach</tr></thead>
  <tbody class="divide-y divide-secondary">
   @forelse($orders as $order)
    <tr class="hover:bg-secondary/40"><td class="px-4 py-4"><a class="font-medium text-blue-300" href="{{ route($portal ? 'portal.service-orders.show' : 'admin.service-orders.show',$order) }}">{{ $order->order_number }}</a></td><td class="px-4 py-4">{{ $order->equipment->name }}</td>
    @unless($portal)<td class="px-4 py-4">{{ $order->customer->name }}</td><td class="px-4 py-4">{{ $order->assignedTechnician?->name ?? 'Não atribuído' }}</td>@endunless
    <td class="px-4 py-4 whitespace-nowrap">{{ $order->created_at->format('d/m/Y') }}</td><td class="px-4 py-4 whitespace-nowrap">{{ $order->estimated_completion_at?->format('d/m/Y H:i') ?? 'Não informada' }}</td><td class="px-4 py-4"><x-service-orders.status :status="$order->status" /></td><td class="px-4 py-4">{{ $order->priority->label() }}</td></tr>
   @empty<tr><td colspan="8" class="px-5 py-12 text-center text-muted">Nenhuma ordem de serviço encontrada.</td></tr>@endforelse
  </tbody>
 </table>
</div>
<div class="mt-5">{{ $orders->links('components.navigation.pagination') }}</div>
