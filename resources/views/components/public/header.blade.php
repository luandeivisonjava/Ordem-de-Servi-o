@props(['items' => [], 'loginUrl' => null, 'registerUrl' => null, 'compact' => false])
<x-navigation.header :items="$items" :compact="$compact" label="Navegação institucional">
 <x-slot:actions>
 @if($registerUrl)<x-buttons.button :href="$registerUrl" variant="secondary">Criar conta</x-buttons.button>@endif
 @if($loginUrl)<x-buttons.button :href="$loginUrl">Entrar</x-buttons.button>@endif
 {{ $actions ?? '' }}
 </x-slot:actions>
</x-navigation.header>
