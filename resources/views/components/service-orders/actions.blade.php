@props(['order', 'checks', 'workLogs', 'technicians'])
@php
 $status=$order->status->value;
 $next=match($status){'received','rejected'=>'under_evaluation','approved'=>'in_progress','in_progress'=>$workLogs->total() ? 'quality_check' : null,'completed'=>'ready_for_delivery','ready_for_delivery'=>'delivered',default=>null};
 if($status==='quality_check' && $order->latestQualityCheck?->result==='passed' && $order->latestQualityCheck?->quality_cycle===$order->quality_cycle) $next='completed';
 $ability=in_array($next,['ready_for_delivery','delivered']) ? 'deliver' : 'technical';
@endphp
@if($status==='open')@can('receive',$order)<x-buttons.button :href="route('admin.service-orders.receipt',$order)">Registrar recebimento e fotos</x-buttons.button>@endcan @endif
@if($next)
 @can($ability,$order)
 <form method="POST" action="{{ route('admin.service-orders.transition',$order) }}" class="space-y-4">@csrf<input type="hidden" name="status" value="{{ $next }}">
 <h3 class="font-semibold">Próxima etapa: {{ \App\Enums\ServiceOrderStatus::from($next)->label() }}</h3>
 @if($next==='quality_check')<x-service-orders.input name="solution_description" label="Solução executada" multiline required maxlength="5000" :value="$order->solution_description" />@endif
 @if($next==='completed')<x-service-orders.input name="final_result" label="Resultado final disponibilizado ao cliente" multiline required maxlength="5000" />@endif
 @if($next==='delivered')<x-service-orders.input name="delivery_recipient" label="Nome de quem recebeu o equipamento" required maxlength="255" />@endif
 <x-service-orders.input name="notes" label="Observação interna da etapa" multiline maxlength="5000" />
 <x-buttons.button type="submit">Confirmar {{ \App\Enums\ServiceOrderStatus::from($next)->label() }}</x-buttons.button>
 </form>
 @endcan
@endif
@if($status==='quality_check' && $order->latestQuote?->status==='approved')@can('technical',$order)<form method="POST" action="{{ route('admin.service-orders.transition',$order) }}" class="mt-5 space-y-3">@csrf<input type="hidden" name="status" value="in_progress"><x-service-orders.input name="notes" label="Observação do retrabalho" maxlength="5000" /><x-buttons.button variant="secondary" type="submit">Retornar à execução</x-buttons.button></form>@endcan @endif
@if($status==='rejected')@can('technical',$order)<details class="mt-5 rounded-xl border border-secondary p-4"><summary class="cursor-pointer text-sm font-medium">Preparar devolução sem reparo</summary><form method="POST" action="{{ route('admin.service-orders.transition',$order) }}" class="mt-4 space-y-4">@csrf<input type="hidden" name="status" value="quality_check"><p class="text-sm text-muted">O orçamento rejeitado não autoriza execução. Registre a ausência de reparo e faça a conferência de saída antes da conclusão e entrega.</p><x-service-orders.input name="solution_description" label="Descrição da devolução sem reparo" multiline required maxlength="5000" /><x-buttons.button type="submit" variant="secondary">Iniciar conferência de saída</x-buttons.button></form></details>@endcan @endif
@unless(in_array($status,['delivered','cancelled']))
 @can('assign',$order)<details class="mt-6 rounded-xl border border-secondary p-4"><summary class="cursor-pointer text-sm font-medium">Gerenciar atribuição</summary><div class="mt-4"><x-team.assignment-form :order="$order" :technicians="$technicians" /><a class="mt-4 inline-block text-xs text-blue-300" href="{{ route('admin.team.assignments.show',$order) }}">Consultar atribuições e exceções administrativas</a></div></details>@endcan
 @can('cancel',$order)<details class="mt-5 rounded-xl border border-red-400/20 p-4"><summary class="cursor-pointer text-sm text-red-200">Cancelar ordem de serviço</summary><form method="POST" action="{{ route('admin.service-orders.transition',$order) }}" class="mt-4 space-y-4">@csrf<input type="hidden" name="status" value="cancelled"><x-service-orders.input name="notes" label="Justificativa obrigatória do cancelamento" multiline required maxlength="5000" /><x-buttons.button type="submit" variant="danger">Confirmar cancelamento</x-buttons.button></form></details>@endcan
@endunless
