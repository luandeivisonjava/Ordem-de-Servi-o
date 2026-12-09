@php
    $orderFilters = in_array($section,['orders','customers','equipment','equipment-history'],true);
@endphp
<form method="GET" action="{{ route('admin.reports.show',$section) }}" data-report-filters class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
<x-forms.select-field name="period" label="Período" :value="$filters['period'] ?? 'month'" :options="['today'=>'Hoje','7days'=>'Últimos 7 dias','30days'=>'Últimos 30 dias','month'=>'Mês atual','previous_month'=>'Mês anterior','custom'=>'Personalizado']" />
<x-service-orders.input name="from" label="Início personalizado" type="date" :value="$filters['from'] ?? null" />
<x-service-orders.input name="until" label="Fim personalizado" type="date" :value="$filters['until'] ?? null" />
@if($orderFilters)
<x-forms.select-field name="date_basis" label="Data de referência" :value="$filters['date_basis'] ?? 'created_at'" :options="['created_at'=>'Abertura','completed_at'=>'Conclusão','delivered_at'=>'Entrega']" />
<x-forms.select-field name="status" label="Status atual" :value="$filters['status'] ?? null" :options="[''=>'Todos', ...\App\Enums\ServiceOrderStatus::options()]" />
<x-forms.select-field name="priority" label="Prioridade" :value="$filters['priority'] ?? null" :options="[''=>'Todas', ...\App\Enums\ServiceOrderPriority::options()]" />
<x-forms.select-field name="service_type" label="Tipo de serviço" :value="$filters['service_type'] ?? null" :options="[''=>'Todos', ...\App\Enums\ServiceOrderType::options()]" />
@endif
@foreach($references as $referenceName=>$reference)
<div><x-service-orders.input :name="$referenceName" :label="$reference['label'].' · ID'" type="text" inputmode="numeric" pattern="[0-9]*" :list="'report-options-'.$referenceName" :value="$filters[$referenceName] ?? null" placeholder="Selecione uma sugestão ou informe o ID" /><datalist id="report-options-{{ $referenceName }}">
@foreach($reference['options'] as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>
@endforeach
</datalist></div>
@endforeach
@if($section==='financial')
<x-forms.select-field name="payment_method" label="Forma de pagamento" :value="$filters['payment_method'] ?? null" :options="[''=>'Todas', ...\App\Services\Finance\FinancialService::METHODS]" />
@endif
@if(in_array($section,['accounts','receivables','payables'],true))
@if($section==='accounts')
<x-forms.select-field name="account_type" label="Tipo de conta" :value="$filters['account_type'] ?? null" :options="[''=>'Todos','receivable'=>'A receber','payable'=>'A pagar']" />
@endif
<x-forms.select-field name="account_status" label="Situação da conta" :value="$filters['account_status'] ?? null" :options="[''=>'Todas','pending'=>'Pendente','partially_paid'=>'Parcial','paid'=>'Liquidada','overdue'=>'Em atraso']" />
@endif
@if($section==='movements')
<x-forms.select-field name="movement_type" label="Tipo de movimentação" :value="$filters['movement_type'] ?? null" :options="[''=>'Todos', ...\App\Enums\StockMovementType::options()]" />
@endif
@if($section==='stock')
<x-forms.select-field name="stock_status" label="Estoque atual" :value="$filters['stock_status'] ?? null" :options="[''=>'Todos','low'=>'No mínimo ou abaixo','zero'=>'Sem disponível','available'=>'Com disponível','reserved'=>'Com reservas']" />
<x-forms.select-field name="is_active" label="Situação do produto" :value="$filters['is_active'] ?? null" :options="[''=>'Todas','1'=>'Ativo','0'=>'Inativo']" />
@endif
<x-forms.select-field name="sort" label="Ordem dos resultados" :value="$filters['sort'] ?? 'desc'" :options="['desc'=>'Decrescente','asc'=>'Crescente']" />
<x-forms.select-field name="per_page" label="Registros por página" :value="$filters['per_page'] ?? 15" :options="[15=>'15 registros',30=>'30 registros',50=>'50 registros']" />
<div class="flex flex-wrap gap-2"><x-buttons.button type="submit">Aplicar filtros</x-buttons.button><x-buttons.button :href="route('admin.reports.show',$section)" variant="secondary">Limpar</x-buttons.button></div>
<p data-report-loading role="status" class="text-xs text-muted sm:col-span-2 xl:col-span-4" hidden>Carregando relatório…</p>
@if($references)<p class="text-xs text-muted sm:col-span-2 xl:col-span-4">Os campos de cadastro sugerem até 100 registros autorizados. Para outros registros, informe o ID do cadastro.</p>
@endif
</form>
