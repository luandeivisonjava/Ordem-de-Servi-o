@props(['items' => [], 'label' => 'Navegação principal'])
@if(count($items))
<nav aria-label="{{ $label }}" {{ $attributes }}>
 <ul class="flex flex-wrap items-center gap-1">
 @foreach($items as $item)
 <li><x-navigation.link :href="$item['href']" :active="$item['active'] ?? false">{{ $item['label'] }}</x-navigation.link></li>
 @endforeach
 </ul>
</nav>
@endif