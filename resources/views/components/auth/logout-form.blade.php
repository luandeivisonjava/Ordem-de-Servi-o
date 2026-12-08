<form method="POST" action="{{ route('logout') }}">
 @csrf
 <x-buttons.button type="submit" variant="secondary" class="w-full">Sair</x-buttons.button>
</form>
