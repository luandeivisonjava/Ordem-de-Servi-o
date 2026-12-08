@props(['name', 'label', 'options', 'selected' => null, 'kind', 'required' => false, 'locked' => false])
@php
 $error=$errors->first($name);
 $items=$options->keyBy('id');
 if($selected) $items->put($selected->id,$selected);
 $id='lookup-'.$name;
@endphp
<x-forms.field :id="$id" :label="$label" :required="$required" :error="$error">
 @if($locked)<input type="hidden" name="{{ $name }}" value="{{ $selected?->id }}">@endif
 <x-forms.select :id="$id" :name="$locked ? null : $name" :disabled="$locked" :required="$required" :invalid="(bool)$error" :aria-describedby="$error ? $id.'-error' : null" :data-lookup-kind="$kind">
  <option value="">Selecione {{ $kind === 'customers' ? 'um cliente' : 'uma categoria' }}</option>
  @foreach($items as $item)
   <option value="{{ $item->id }}" @selected($selected?->id === $item->id) data-capacity-unit="{{ $kind === 'categories' ? $item->capacity_unit : '' }}">{{ $item->name }}{{ $kind === 'customers' && $item->document ? ' · '.$item->document : '' }}{{ $item->status->value === 'inactive' ? ($kind === 'categories' ? ' (inativa)' : ' (inativo)') : '' }}</option>
  @endforeach
 </x-forms.select>
</x-forms.field>
