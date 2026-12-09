@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />@endsection
@section('content')
 <x-auth.feedback />
 <nav class="mb-6 flex flex-wrap gap-2 text-sm" aria-label="Estoque">@foreach(['index'=>'Saldos','movements'=>'Movimentações','reservations'=>'Reservas'] as $route=>$label)<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300" href="{{ route('admin.stock.'.$route) }}">{{ $label }}</a>@endforeach @can('manage',\App\Models\StockBalance::class)<a class="rounded-lg border border-secondary px-3 py-2 text-blue-300" href="{{ route('admin.stock.operations.create') }}">Registrar operação</a>@endcan</nav>
 @if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger"><ul class="list-inside list-disc text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alerts.alert></div>@endif
 @yield('stock-content')
@endsection
