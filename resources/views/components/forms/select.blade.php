@props(['id', 'name', 'invalid' => false])
<select id="{{ $id }}" name="{{ $name }}" @if($invalid) aria-invalid="true" @endif {{ $attributes->class('form-control') }}>{{ $slot }}</select>