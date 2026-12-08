@props(['name', 'label', 'id', 'type' => 'text', 'bag' => 'default', 'hint' => null, 'autocomplete' => null, 'value' => null])
@php
 $message = $errors->getBag($bag)->first($name);
 $describedBy = trim(($hint ? $id.'-hint ' : '').($message ? $id.'-error' : ''));
@endphp
<x-forms.field :id="$id" :label="$label" :hint="$hint" :error="$message" :required="true">
 <x-forms.input :id="$id" :name="$name" :type="$type" :autocomplete="$autocomplete" :value="$type === 'password' ? null : old($name, $value)" :invalid="(bool) $message" :aria-describedby="$describedBy ?: null" :aria-required="true" required {{ $attributes }} />
</x-forms.field>
