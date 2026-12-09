@props(['name', 'label', 'value' => null])
<x-forms.model-field :record="new \App\Models\ServiceOrder" :name="$name" :label="$label" :value="$value" :id="'order-input-'.\Illuminate\Support\Str::random(10)" {{ $attributes }} />
