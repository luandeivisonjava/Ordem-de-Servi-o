@props(['name', 'label', 'options', 'value' => null, 'required' => false])
@php
 $error = $errors->first($name);
 $selectedValue = old($name, $value instanceof \BackedEnum ? $value->value : $value);
 if(!is_scalar($selectedValue)) $selectedValue='';
 $id='select-'.$name;
@endphp
<x-forms.field :id="$id" :label="$label" :required="$required" :error="$error">
 <x-forms.select :id="$id" :name="$name" :required="$required" :invalid="(bool)$error" :aria-describedby="$error ? $id.'-error' : null" {{ $attributes }}>
 @foreach($options as $key=>$optionLabel)
 <option value="{{ $key }}" @selected((string)$selectedValue === (string)$key)>{{ $optionLabel }}</option>
 @endforeach
 </x-forms.select>
</x-forms.field>
