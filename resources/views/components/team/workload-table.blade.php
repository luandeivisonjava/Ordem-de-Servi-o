@props(['technicians'])
<x-tables.table caption="Carga atual por técnico"><x-slot:head><tr><th>Técnico / especialidades</th><th>Disponibilidade</th><th>OS ativas</th><th>Em avaliação</th><th>Em execução</th><th>Qualidade</th><th>Atrasadas</th><th>Capacidade de referência</th></tr></x-slot:head>
@forelse($technicians as $technician)
<tr><td>
@if($technician->employee)<a class="text-blue-300" href="{{ route('admin.team.employees.show',$technician->employee) }}">{{ $technician->name }}</a>
@else{{ $technician->name }}@endif<p class="mt-1 max-w-64 text-xs text-muted">{{ $technician->employee?->technicianProfile?->specialties->pluck('name')->join(', ') ?: 'Não informadas' }}</p></td><td>{{ $technician->is_active && $technician->employee?->status==='active' && $technician->employee?->technicianProfile?->is_available ? 'Disponível':'Indisponível' }}</td><td><a class="text-blue-300" href="{{ route('admin.service-orders.index',['technician_id'=>$technician->id]) }}">{{ $technician->active_orders }}</a></td><td>{{ $technician->evaluation_orders }}</td><td>{{ $technician->execution_orders }}</td><td>{{ $technician->quality_orders }}</td><td>{{ $technician->overdue_orders }}</td><td>{{ $technician->employee?->technicianProfile?->service_capacity ?? 'Não configurada' }}</td></tr>
@empty
<tr><td colspan="8" class="text-muted">Nenhum técnico encontrado.</td></tr>
@endforelse
</x-tables.table>
<div class="mt-4">{{ $technicians->links('components.navigation.pagination') }}</div>
