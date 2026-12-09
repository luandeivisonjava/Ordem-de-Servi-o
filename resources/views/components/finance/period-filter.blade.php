<form method="GET" class="mb-6 grid items-end gap-4 rounded-xl border border-secondary bg-surface p-4 sm:grid-cols-2 xl:grid-cols-5">
<x-forms.select-field name="period" label="Período efetivo" :value="$filters['period'] ?? 'month'" :options="['today'=>'Hoje','7days'=>'Últimos 7 dias','30days'=>'Últimos 30 dias','month'=>'Mês atual','previous_month'=>'Mês anterior','custom'=>'Personalizado']" />
<x-service-orders.input name="from" label="De (personalizado)" type="date" :value="$filters['from'] ?? ''" /><x-service-orders.input name="until" label="Até (personalizado)" type="date" :value="$filters['until'] ?? ''" />
<x-forms.select-field name="payment_method" label="Forma de pagamento" :value="$filters['payment_method'] ?? ''" :options="[''=>'Todas']+\App\Services\Finance\FinancialService::METHODS" />
@isset($categories)<x-forms.select-field name="financial_category_id" label="Categoria" :value="$filters['financial_category_id'] ?? ''" :options="[''=>'Todas']+$categories->pluck('name','id')->all()" />
@endisset
<x-buttons.button type="submit">Aplicar período</x-buttons.button></form>
