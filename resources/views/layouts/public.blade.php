<x-layouts.document :title="$title ?? 'Controle de Serviços'">
 <x-public.header :items="$navigation ?? []" :login-url="$loginUrl ?? null" :register-url="$registerUrl ?? null" :compact="$landing ?? false">
 <x-slot:actions>@yield('header-actions')</x-slot:actions>
 
 </x-public.header>
 <main id="main-content" tabindex="-1" @class(['page-container flex-1', 'py-8 sm:py-10' => !($landing ?? false)])>@yield('content')</main>
 <x-public.footer :expanded="$landing ?? false" />
</x-layouts.document>
