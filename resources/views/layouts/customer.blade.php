<x-layouts.document :title="$title ?? 'Controle de Serviços'">
 <x-customer.header :items="$navigation ?? []" :user-name="$userName ?? null">
 <x-slot:actions>@yield('header-actions')</x-slot:actions>
 <x-slot:notifications>@yield('notifications')</x-slot:notifications>
 <x-slot:profile>@yield('profile-menu')</x-slot:profile>
 </x-customer.header>
 <main id="main-content" tabindex="-1" class="page-container flex-1 py-8 sm:py-10">@yield('content')</main>
 <x-customer.footer />
</x-layouts.document>