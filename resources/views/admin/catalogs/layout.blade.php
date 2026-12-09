@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />@endsection
@section('content')
 <x-auth.feedback />
 <nav aria-label="Catálogos" class="mb-8 flex flex-wrap gap-2 text-sm">@foreach(['services'=>'Serviços','products'=>'Produtos','service-categories'=>'Categorias de serviços','product-categories'=>'Categorias de produtos'] as $route=>$label)<a href="{{ route('admin.'.$route.'.index') }}" @class(['rounded-lg border px-3 py-2','border-blue-400/40 bg-blue-400/10 text-blue-200'=>request()->routeIs('admin.'.$route.'.*'),'border-secondary text-muted hover:text-white'=>!request()->routeIs('admin.'.$route.'.*')])>{{ $label }}</a>@endforeach</nav>
 @if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger"><p class="font-medium">Não foi possível salvar. Revise os campos indicados.</p><ul class="mt-2 list-inside list-disc text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alerts.alert></div>@endif
 @yield('catalog-content')
@endsection
