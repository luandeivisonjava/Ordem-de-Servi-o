@props(['record'])
<x-forms.select-field name="is_active" label="Situação" :options="['1'=>'Ativo','0'=>'Inativo']" :value="$record->exists ? ($record->is_active ? '1':'0') : '1'" required />
@if($record->exists && $record->is_active)
 <label class="flex items-start gap-3 text-sm leading-6"><input class="mt-1 accent-accent" type="checkbox" name="deactivation_confirmed" value="1" @checked(old('deactivation_confirmed'))>Confirmo a inativação, caso tenha selecionado a situação Inativo. Os registros históricos serão preservados.</label>
@endif
