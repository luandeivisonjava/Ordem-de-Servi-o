@extends('layouts.admin')
@section('profile-menu')
 <x-auth.logout-form />
@endsection
@section('content')
 <x-auth.feedback />
 @yield('customer-content')
@endsection
