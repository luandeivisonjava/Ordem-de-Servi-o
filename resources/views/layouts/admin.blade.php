<x-layouts.document :title="$title ?? 'Controle de Serviços'">
 <x-admin.header :items="$navigation ?? \App\Support\AdminNavigation::items()" :user-name="$userName ?? auth()->user()?->name">
 <x-slot:actions>@yield('header-actions')</x-slot:actions>
 <x-slot:notifications><x-notifications.bell />@yield('notifications')</x-slot:notifications>
 <x-slot:profile>@yield('profile-menu')</x-slot:profile>
 </x-admin.header>
 <main id="main-content" tabindex="-1" class="page-container flex-1 py-8 sm:py-10">@yield('content')</main>
 <x-admin.footer />
</x-layouts.document>
