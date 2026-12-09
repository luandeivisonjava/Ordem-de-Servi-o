@extends('admin.catalogs.layout')
@php($title='Categoria de '.mb_strtolower($catalog['label']).' | Controle de Serviços')
@section('catalog-content')
 <a class="text-sm text-blue-300" href="{{ route('admin.'.$catalog['categoryRoute'].'.index') }}">Categorias de {{ mb_strtolower($catalog['label']) }}</a><h1 class="mb-6 mt-4 text-3xl font-semibold">{{ $record->exists?'Editar':'Cadastrar' }} categoria</h1>
 <form method="POST" action="{{ $record->exists?route('admin.'.$catalog['categoryRoute'].'.update',$record->id):route('admin.'.$catalog['categoryRoute'].'.store') }}" class="space-y-6">@csrf @if($record->exists)@method('PUT')@endif<x-cards.card title="Categoria"><div class="space-y-5"><x-forms.model-field :record="$record" name="name" label="Nome" required maxlength="120" /><x-forms.model-field :record="$record" name="description" label="Descrição" multiline maxlength="5000" /><x-catalogs.state-field :record="$record" /></div></x-cards.card><x-buttons.button type="submit">Salvar categoria</x-buttons.button></form>
@endsection
