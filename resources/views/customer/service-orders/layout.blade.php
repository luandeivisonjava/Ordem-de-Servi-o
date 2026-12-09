@extends('layouts.customer')
@php
 $userName=auth()->user()->name;
 $navigation=[['label'=>'Visão geral','href'=>route('portal.dashboard'),'active'=>false],['label'=>'Minhas ordens','href'=>route('portal.service-orders.index'),'active'=>true]];
@endphp
@section('profile-menu')<x-auth.logout-form />@endsection
@section('content')
 <x-auth.feedback />
 @if($errors->any())<div class="mb-6"><x-alerts.alert variant="danger">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</x-alerts.alert></div>@endif
 @yield('order-content')
@endsection
