@props(['id', 'name', 'invalid' => false])
<input id="{{ $id }}" name="{{ $name }}" @if($invalid) aria-invalid="true" @endif {{ $attributes->class('form-control') }} />