@props(['order','technicians'])
@can('assign',$order)
<form method="POST" action="{{ route('admin.service-orders.assign',$order) }}" class="space-y-4">
@csrf<input type="hidden" name="assignment_version" value="{{ $order->assignment_version }}">
<x-forms.select-field name="assigned_technician_id" label="Novo técnico responsável" :options="(auth()->user()->role->value==='admin'?[''=>'Retirar atribuição']:[''=>'Selecione um técnico'])+$technicians->pluck('name','id')->all()" :required="auth()->user()->role->value!=='admin'" :value="$order->assigned_technician_id" />
<p class="text-xs text-muted">Para retirar a atribuição, somente o administrador pode selecionar essa opção. Técnicos precisam de conta e cadastro ativos.</p>
<x-service-orders.input name="notes" label="Justificativa da atribuição ou transferência" multiline required maxlength="5000" />
@if(auth()->user()->role->value==='admin')<label class="flex items-start gap-3 text-sm text-muted"><input class="mt-1" type="checkbox" name="availability_override" value="1">Autorizo excepcionalmente um técnico indisponível.</label><x-service-orders.input name="override_reason" label="Justificativa própria da exceção (quando marcada)" multiline maxlength="5000" />
@endif
<x-buttons.button type="submit">Registrar atribuição</x-buttons.button></form>
@endcan
