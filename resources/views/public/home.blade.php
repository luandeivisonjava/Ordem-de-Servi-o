@extends('layouts.public')
@php
 $title = 'Controle de Serviços | Sua operação, sob controle';
 $landing = true;
 $navigation = [
 ['label' => 'Início', 'href' => '#home'],
 ['label' => 'Recursos', 'href' => '#resources'],
 ['label' => 'Benefícios', 'href' => '#benefits'],
 ['label' => 'Funcionalidades', 'href' => '#features'],
 ];
@endphp
@section('header-actions')
 <x-buttons.button variant="secondary" data-dialog-open="login-modal">Entrar</x-buttons.button>
 <x-buttons.button data-dialog-open="register-modal">Criar conta</x-buttons.button>
@endsection
@section('content')
 <div class="pt-5"><x-auth.feedback /></div>
 <x-public.landing.hero />
 <x-public.landing.resources />
 <x-public.landing.benefits />
 <x-public.landing.photo-record />
 <x-public.landing.workflow />
 <section class="landing-section">
  <div class="relative overflow-hidden rounded-3xl border border-accent/30 bg-surface px-6 py-12 text-center sm:p-16">
   <div aria-hidden="true" class="pointer-events-none absolute -top-32 left-1/2 size-80 -translate-x-1/2 rounded-full bg-accent/10 blur-3xl"></div>
   <p class="section-eyebrow">O próximo passo da sua gestão</p>
   <h2 class="relative mx-auto mt-4 max-w-2xl text-3xl font-semibold tracking-tight sm:text-4xl">Comece a organizar seus serviços hoje mesmo.</h2>
   <p class="mx-auto mt-5 max-w-xl leading-7 text-muted">Tenha mais controle sobre seus atendimentos e ofereça uma experiência melhor aos seus clientes.</p>
   <x-buttons.button class="relative mt-8" data-dialog-open="register-modal">Criar minha conta</x-buttons.button>
   <p class="mt-4 text-sm text-muted">Cadastro público exclusivo para clientes.</p>
  </div>
 </section>
 <x-public.landing.access-modals />
@endsection
