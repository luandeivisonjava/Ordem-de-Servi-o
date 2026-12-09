@extends('admin.finance.layout')
@section('finance-content')
@can('manage',\App\Models\FinancialAccount::class)<x-cards.card title="Cadastrar categoria"><form method="POST" action="{{ route('admin.finance.categories.store') }}" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
@csrf<x-service-orders.input name="name" label="Nome" required maxlength="255" /><x-forms.select-field name="type" label="Tipo" :options="['receivable'=>'Receita','payable'=>'Despesa']" required /><x-service-orders.input name="description" label="Descrição" maxlength="5000" /><input type="hidden" name="is_active" value="1"><x-buttons.button type="submit">Cadastrar</x-buttons.button></form></x-cards.card>
@endcan
<div class="mt-6 space-y-3">
@foreach($categories as $category)<x-cards.card :title="$category->name"><p class="text-sm text-muted">{{ $category->type==='receivable'?'Receita':'Despesa' }} · {{ $category->is_active?'Ativa':'Inativa' }} · {{ $category->accounts_count }} conta(s)</p><p class="mt-2 text-sm text-muted">{{ $category->description }}</p>
@can('manage',\App\Models\FinancialAccount::class)<details class="mt-4"><summary class="cursor-pointer text-sm text-blue-300">Editar categoria</summary><form method="POST" action="{{ route('admin.finance.categories.update',$category) }}" class="mt-4 grid items-end gap-4 sm:grid-cols-2">
@csrf @method('PUT')<input type="hidden" name="type" value="{{ $category->type }}"><x-service-orders.input :name="'name'" label="Nome" :value="$category->name" required maxlength="255" /><x-forms.select-field name="is_active" label="Situação" :options="['1'=>'Ativa','0'=>'Inativa']" :value="$category->is_active?1:0" /><x-service-orders.input name="description" label="Descrição" :value="$category->description" maxlength="5000" /><x-buttons.button type="submit" variant="secondary">Salvar categoria</x-buttons.button></form></details>
@endcan</x-cards.card>
@endforeach</div><div class="mt-4">{{ $categories->links('components.navigation.pagination') }}</div>
@endsection
