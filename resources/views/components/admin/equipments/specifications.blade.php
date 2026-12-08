@props(['equipment'])
@php
 $rows=old('technical_specifications',$equipment->technical_specifications ?? []);
 if(!is_array($rows)) $rows=[];
 $rows=array_slice($rows,0,20);
 while(count($rows)<3) $rows[]=['name'=>'','value'=>''];
@endphp
<div data-specifications>
 <p class="mb-4 text-sm text-muted">Características adicionais em pares de nome e valor. Até 20 especificações; deixe as linhas não utilizadas em branco.</p>
 @error('technical_specifications')<p class="mb-3 text-sm text-red-300">{{ $message }}</p>@enderror
 <div data-specification-rows class="space-y-4">
 @foreach($rows as $index=>$row)
  <div class="grid gap-3 sm:grid-cols-2" data-specification-row>
   @error('technical_specifications.'.$index)<p class="text-sm text-red-300 sm:col-span-2">{{ $message }}</p>@enderror
   @foreach(['name'=>'Característica','value'=>'Valor'] as $key=>$label)
    @php($fieldError=$errors->first('technical_specifications.'.$index.'.'.$key))
    <x-forms.field :id="'spec-'.$index.'-'.$key" :label="$label.' '.($index+1)" :error="$fieldError">
     <x-forms.input :id="'spec-'.$index.'-'.$key" :name="'technical_specifications['.$index.']['.$key.']'" :value="is_array($row) && is_scalar($row[$key] ?? '') ? ($row[$key] ?? '') : ''" :maxlength="$key === 'name' ? 80 : 255" :invalid="(bool)$fieldError" :aria-describedby="$fieldError ? 'spec-'.$index.'-'.$key.'-error' : null" />
    </x-forms.field>
   @endforeach
  </div>
 @endforeach
 </div>
 <button type="button" data-add-specification class="mt-4 hidden rounded-lg border border-secondary px-4 py-2 text-sm hover:bg-secondary">Adicionar característica</button>
</div>
