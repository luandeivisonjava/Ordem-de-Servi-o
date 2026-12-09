@extends('layouts.admin')
@section('profile-menu')<x-auth.logout-form />@endsection
@section('content')
 <x-auth.feedback />
 @if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger"><p class="font-medium">Não foi possível concluir a operação.</p><ul class="mt-2 list-inside list-disc text-sm">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></x-alerts.alert></div>@endif
 @yield('order-content')
@endsection
