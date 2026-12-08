@props(['id', 'name', 'invalid' => false])
<textarea id="{{ $id }}" name="{{ $name }}" @if($invalid) aria-invalid="true" @endif {{ $attributes->class('form-control') }}>{{ $slot }}</textarea>