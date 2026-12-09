@props(['order'])
@php
 $rows=old('items',[['item_type'=>'service','description'=>'','quantity'=>'1','unit_price'=>'0.00']]);
 if(!is_array($rows)) $rows=[];
 $rows=array_slice(array_filter($rows,'is_array'),0,30);
 if(!$rows) $rows=[['item_type'=>'service','description'=>'','quantity'=>'1','unit_price'=>'0.00']];
@endphp
<form method="POST" action="{{ route('admin.service-orders.prepare',$order) }}" class="mb-6 space-y-5" data-quote-form data-catalog-url="{{ route('admin.service-orders.catalog-options',$order) }}">@csrf
 <h3 class="font-semibold">Nova versão do orçamento</h3><p class="text-sm text-muted">Valores em reais, com ponto decimal. O total será calculado no servidor. Quantidades inteiras de 1 a 1000.</p>
 <div class="space-y-4" data-quote-rows>
 @foreach($rows as $index=>$row)
 <div class="grid gap-3 rounded-xl border border-secondary p-4 sm:grid-cols-2" data-quote-row>
 <x-catalogs.quote-picker :index="$index" :row="$row" />
 <x-forms.select-field :name="'items['.$index.'][item_type]'" label="Tipo de item" :value="is_scalar($row['item_type'] ?? null) ? $row['item_type'] : ''" :options="['service'=>'Serviço','part'=>'Peça']" required />
 @foreach(['description'=>'Descrição','quantity'=>'Quantidade','unit_price'=>'Valor unitário (R$)'] as $field=>$label)<x-service-orders.input :name="'items['.$index.']['.$field.']'" :label="$label" :value="is_scalar($row[$field] ?? null) ? $row[$field] : ''" :maxlength="$field==='description' ? 255 : 12" required />@endforeach
 <button type="button" class="text-left text-sm text-red-200 hidden" data-remove-quote-item>Remover item</button>
 </div>
 @endforeach
 </div>
 <button type="button" class="hidden text-sm text-blue-300" data-add-quote-item>Adicionar serviço ou peça</button>
 <noscript><p class="text-sm text-muted">Para adicionar vários itens, habilite JavaScript.</p></noscript>
 <x-service-orders.input name="discount" label="Desconto total (R$)" value="0.00" maxlength="12" />
 <x-service-orders.input name="notes" label="Observação do orçamento — disponível ao cliente" multiline maxlength="5000" />
 <x-buttons.button type="submit">Publicar nova versão para aprovação</x-buttons.button>
</form>
