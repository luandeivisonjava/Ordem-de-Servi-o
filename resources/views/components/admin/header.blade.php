@props(['items' => [], 'userName' => null])
<x-navigation.header :items="$items" label="Navegação administrativa">
 <x-slot:actions>
 {{ $notifications ?? '' }}
 @if(isset($profile) && $profile->isNotEmpty())
 <x-navigation.profile :user-name="$userName ?? 'Perfil'">{{ $profile }}</x-navigation.profile>
 @else
 @if($userName)<span class="text-sm text-muted">{{ $userName }}</span>@endif
 @endif
 {{ $actions ?? '' }}
 </x-slot:actions>
</x-navigation.header>