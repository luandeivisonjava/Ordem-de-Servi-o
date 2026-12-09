<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>{{ $document->title }}</title>
<style>
@page { margin: 42pt 24pt 38pt; } body { font-family: 'DejaVu Sans', sans-serif; color:#172033; font-size:9pt; background:white; }
h1 { font-size:20pt; color:#1d4ed8; margin:0 0 8pt; } h2 { font-size:12pt; color:#1e3a8a; page-break-after:avoid; }
p { line-height:1.5; } .muted { color:#475569; font-size:8pt; } table { width:100%; border-collapse:collapse; table-layout:fixed; margin-top:12pt; font-size:8pt; }
thead { display:table-header-group; } th { background:#eaf1ff; color:#1e3a8a; font-weight:bold; } th,td { border:0.5pt solid #dbe3ee; padding:5pt; vertical-align:top; overflow-wrap:break-word; }
tr { page-break-inside:avoid; } .number { white-space:nowrap; font-size:7.5pt; } .metrics td { width:50%; } .note { border-left:3pt solid #3b82f6; padding:7pt; background:#f5f8ff; }
</style></head><body>
<h1>{{ $document->title }}</h1><p class="muted">Gerado em {{ $document->generatedAt }} · {{ $document->count }} registros</p>
<p class="muted">Filtros: @forelse($document->filters as $key=>$value) @if(is_scalar($value)) {{ \App\Support\ReportLabels::filter($key) }}: {{ \App\Support\ReportLabels::value($key,$value) }}; @endif @empty Período padrão: mês atual. @endforelse</p>
<p class="note">{{ $document->note }}</p>
@if($metrics)<h2>Identificação e indicadores</h2><table class="metrics"><tbody>
@foreach($metrics as $label=>$value)<tr><td>{{ $label }}</td><td>{{ $value }}</td></tr>@endforeach
</tbody></table>@endif
@foreach($charts as $label=>$chartRows)<h2>{{ $label }}</h2><table><thead><tr><th>Referência</th><th>Valor</th></tr></thead><tbody>
@forelse($chartRows as $row)<tr><td>{{ $row['label'] }}</td><td>{{ $row['display'] ?? $row['value'] }}</td></tr>@empty<tr><td colspan="2">Sem registros.</td></tr>@endforelse
</tbody></table>@endforeach
@php
 $longTexts=[];
@endphp
@if($showDetails)<h2>Dados detalhados</h2><table><thead><tr>@foreach($document->columns as $column)<th>{{ $column[0] }}</th>@endforeach</tr></thead><tbody>
@forelse($rows as $row)<tr>@foreach($document->columns as $key=>$column)
@php
 $cell=\App\Support\ReportTable::cell($row,$key,$column);$long=mb_strlen($cell)>180||preg_match('/\S{35,}/u',$cell);
 if($long)$longTexts[]=['reference'=>$row->order_number??$row->code??$row->_report_id??'', 'label'=>$column[0],'text'=>$cell];
@endphp
<td @if(in_array($column[1] ?? '',['money','quantity','day'],true)) class="number" @endif>{{ $long?'Texto integral abaixo':$cell }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($document->columns) }}">Nenhum registro para os filtros selecionados.</td></tr>@endforelse
</tbody></table>@endif
@foreach($longTexts as $text)<h2>{{ $text['reference'] }} · {{ $text['label'] }}</h2><p>{{ preg_replace('/(\S{30})(?=\S)/u',"$1\u{200B}",$text['text']) }}</p>@endforeach
</body></html>
