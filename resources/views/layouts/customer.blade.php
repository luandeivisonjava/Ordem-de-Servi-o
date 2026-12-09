<x-layouts.document :title="$title ?? 'Controle de Serviços'">
 <x-customer.header :items="auth()->check() ? \App\Support\PortalNavigation::items() : ($navigation ?? [])" :user-name="$userName ?? auth()->user()?->name">
 <x-slot:actions>@yield('header-actions')</x-slot:actions>
 <x-slot:notifications><x-notifications.bell />@yield('notifications')</x-slot:notifications>
 <x-slot:profile>@hasSection('profile-menu')@yield('profile-menu')@else<x-auth.logout-form />@endif</x-slot:profile>
 </x-customer.header>
 <main id="main-content" tabindex="-1" class="page-container flex-1 py-8 sm:py-10">@yield('content')</main>
 <x-customer.footer />
</x-layouts.document>
