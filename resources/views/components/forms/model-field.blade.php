@props(['record', 'name', 'label', 'type' => 'text', 'required' => false, 'multiline' => false, 'value' => null, 'hint' => null, 'id' => null])
@php
 $error = $errors->first($name);
 $fieldValue = old($name, $value ?? $record->getAttribute($name));
 if(!is_scalar($fieldValue) && $fieldValue !== null) $fieldValue = '';
 $id = $id ?? 'field-'.str_replace(['.','[',']'], '-', $name);
 $described = trim(($hint ? $id.'-hint ' : '').($error ? $id.'-error' : ''));
@endphp
<x-forms.field :id="$id" :label="$label" :required="$required" :error="$error" :hint="$hint">
 @if($multiline)
 <x-forms.textarea :id="$id" :name="$name" :invalid="(bool)$error" :aria-describedby="$described ?: null" rows="4" {{ $attributes }}>{{ $fieldValue }}</x-forms.textarea>
 @else
 <x-forms.input :id="$id" :name="$name" :type="$type" :required="$required" :invalid="(bool)$error" :aria-describedby="$described ?: null" :value="$fieldValue" {{ $attributes }} />
 @endif
</x-forms.field>
