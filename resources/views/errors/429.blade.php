@extends('layouts.public')
@section('content')
 <div class="mx-auto max-w-lg py-16"><x-cards.card title="Muitas tentativas" description="Aguarde um minuto antes de tentar novamente."><x-buttons.button :href="route('login')">Voltar ao login</x-buttons.button></x-cards.card></div>
@endsection
