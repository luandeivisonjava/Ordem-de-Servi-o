@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />
@endsection
@section('content')
<x-auth.feedback />
<div class="mb-8 flex flex-wrap items-end justify-between gap-4">
    <div><p class="text-sm font-medium text-blue-300">Controle de Serviços / Relatórios</p><h1 class="mt-2 text-3xl font-semibold tracking-tight">{{ $sections[$section] }}</h1><p class="mt-3 text-sm text-muted">Dados da operação. Decisões com contexto.</p></div>
    <div class="flex flex-wrap items-center gap-3"><x-badges.badge>Somente leitura</x-badges.badge><x-buttons.button :href="route('admin.reports.export', ['section'=>$section, ...\Illuminate\Support\Arr::except($filters, ['page'])])" variant="secondary">Exportar CSV</x-buttons.button><x-buttons.button :href="route('admin.reports.pdf', ['section'=>$section, ...\Illuminate\Support\Arr::except($filters, ['page'])])" variant="secondary">Baixar PDF</x-buttons.button></div>
</div>
<nav aria-label="Relatórios gerenciais" class="mb-6 flex flex-wrap gap-2 text-sm">
@foreach($sections as $key=>$label)
    <a href="{{ route('admin.reports.show', ['section'=>$key, ...\Illuminate\Support\Arr::only($filters,['period','from','until'])]) }}" @if($key===$section) aria-current="page" @endif class="rounded-lg border px-3 py-2 transition-colors {{ $key===$section ? 'border-accent bg-accent/10 text-blue-300' : 'border-secondary text-muted hover:bg-secondary hover:text-content' }}">{{ $label }}</a>
@endforeach
</nav>
@if($errors->any())
<div class="mb-6"><x-alerts.alert variant="danger"><ul class="list-inside list-disc">
@foreach($errors->all() as $error)<li>{{ $error }}</li>
@endforeach
</ul></x-alerts.alert></div>
@endif
<div class="mb-6"><x-cards.card title="Período e filtros" description="A data de referência de cada indicador está descrita abaixo dos filtros.">
    @include('admin.reports.filters')
</x-cards.card></div>
<div class="mb-6 flex flex-wrap items-center justify-between gap-2 text-xs text-muted"><p>{{ $period[0]->format('d/m/Y') }} a {{ $period[1]->format('d/m/Y') }} · {{ config('app.timezone') }}</p><p>{{ $rows->total() }} registros · {{ $rows->perPage() }} por página</p></div>
<div class="mb-8"><x-alerts.alert>{{ $table->note }}</x-alerts.alert></div>
@if($table->metrics)
<div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
@foreach($table->metrics as $label=>$value)
    <x-cards.card><p class="text-xs leading-5 text-muted">{{ $label }}</p><p class="mt-3 break-words text-2xl font-semibold tracking-tight">{{ $value }}</p></x-cards.card>
@endforeach
</div>
@endif
@if($table->charts)
<div class="mb-8 grid items-start gap-5 lg:grid-cols-2">
@foreach($table->charts as $chartTitle=>$chart)
    <x-reports.chart :title="$chartTitle" :rows="$chart" />
@endforeach
</div>
@endif
<section aria-labelledby="report-details"><div class="mb-4"><h2 id="report-details" class="text-lg font-semibold">Dados detalhados</h2><p class="mt-1 text-sm text-muted">A exportação inclui todos os registros dos filtros aplicados.</p></div>
<p class="mb-3 text-xs text-muted sm:hidden">Deslize a tabela para consultar todas as colunas.</p>
<x-tables.table :caption="$sections[$section]" tabindex="0" role="region" :aria-label="$sections[$section]">
<x-slot:head><tr>
@foreach($table->columns as $column)<th scope="col" class="whitespace-nowrap">{{ $column[0] }}</th>
@endforeach
</tr></x-slot:head>
@forelse($rows as $row)
<tr class="hover:bg-secondary/30">
@foreach($table->columns as $key=>$column)<td class="max-w-xs {{ in_array($key,['order_number','code','month'],true) || in_array($column[1] ?? '',['money','quantity','date','day','minutes'],true) ? 'whitespace-nowrap' : 'break-words' }}">{{ \App\Support\ReportTable::cell($row,$key,$column) }}</td>
@endforeach
</tr>
@empty
<tr><td colspan="{{ count($table->columns) }}"><div class="py-8 text-center"><p class="font-medium">Nenhum registro neste período</p><p class="mt-2 text-muted">Ajuste os filtros para consultar outros dados da operação.</p></div></td></tr>
@endforelse
</x-tables.table>
<div class="mt-5">{{ $rows->links('components.navigation.pagination') }}</div>
</section>
<p class="mt-8 text-xs text-muted">Consulta em {{ now()->format('d/m/Y H:i') }}. Valores financeiros em reais, quando autorizados. Nenhum relatório altera os dados operacionais.</p>
@endsection
