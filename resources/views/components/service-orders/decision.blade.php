@props(['order', 'portal' => false])
@if($order->status->value === 'awaiting_approval' && $order->latestQuote?->status === 'pending')
 @can('decide',$order)
 <form method="POST" action="{{ route($portal ? 'portal.service-orders.decide' : 'admin.service-orders.decide',$order) }}" class="mt-5 space-y-4 rounded-xl border border-blue-400/30 p-5">@csrf
 <h3 class="font-semibold">Decidir orçamento · versão {{ $order->latestQuote->version }}</h3>
 <input type="hidden" name="quote_id" value="{{ $order->latestQuote->id }}">
 <x-forms.select-field name="decision" label="Decisão" :options="['approved'=>'Aprovar orçamento','rejected'=>'Rejeitar orçamento']" required />
 <x-service-orders.input name="notes" :label="$portal ? 'Observação ou motivo da rejeição' : 'Decisão presencial: quem informou e observação'" multiline maxlength="5000" />
 <p class="text-xs leading-5 text-muted">A rejeição exige um motivo. {{ $portal ? 'Confira os valores antes de confirmar.' : 'Em decisões presenciais, a observação e a identificação de quem informou são obrigatórias.' }}</p>
 <x-buttons.button type="submit">Confirmar decisão</x-buttons.button>
 </form>
 @endcan
@endif
