@extends('admin.service-orders.layout')
@php($title='Recebimento | Controle de Serviços')
@section('order-content')
 <a class="text-sm text-blue-300" href="{{ route('admin.service-orders.show',$order) }}">{{ $order->order_number }}</a><h1 class="mt-4 text-3xl font-semibold">Receber equipamento</h1><p class="mb-6 mt-2 text-muted">{{ $order->equipment->name }} · {{ $order->customer->name }}</p>
 <form method="POST" action="{{ route('admin.service-orders.receive',$order) }}" enctype="multipart/form-data" class="space-y-6" data-order-receipt>@csrf
 <x-cards.card title="Condição de entrada"><div class="grid gap-5 md:grid-cols-2">
 <x-service-orders.input name="physical_condition" label="Condição física" multiline required maxlength="5000" hint="Descreva riscos, trincas, amassados, peças faltantes, danos no display e sinais de queda ou oxidação." />
 <x-service-orders.input name="functional_condition" label="Condição funcional" multiline required maxlength="5000" />
 <x-service-orders.input name="reported_accessories" label="Cabos e acessórios recebidos ou ausentes" multiline maxlength="5000" />
 <x-service-orders.input name="appearance_notes" label="Outras observações de aparência" multiline maxlength="5000" />
 <x-service-orders.input name="customer_observations" label="Observações do cliente" multiline maxlength="5000" />
 </div></x-cards.card>
 <x-cards.card title="Fotografias de entrada" description="Mínimo de 5 e máximo de 20 imagens. JPEG, PNG ou WebP, até 10 MB por imagem. Os originais são preservados.">
 <div class="space-y-5"><x-forms.field id="receipt-photos" label="Selecionar fotografias" required><x-forms.input id="receipt-photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-photo-files /></x-forms.field>
 <div class="hidden" data-camera-control><label class="block text-sm font-medium" for="receipt-camera">Fotografar com a câmera</label><input id="receipt-camera" class="form-control mt-2" type="file" accept="image/*" capture="environment" data-photo-camera></div>
 <p class="text-xs leading-5 text-muted">A captura depende do dispositivo e do navegador. Você também pode selecionar arquivos existentes. Em caso de erro no envio, selecione novamente as fotografias.</p>
 <p class="font-medium text-blue-300" data-photo-count aria-live="polite">Selecione pelo menos cinco fotografias.</p><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-photo-previews></div>
 <noscript><p class="text-sm text-muted">Selecione as cinco ou mais fotos de uma vez. Descrições individuais e remoção antes do envio estão disponíveis com JavaScript.</p></noscript>
 <label class="flex items-start gap-3 text-sm"><input class="mt-1 accent-accent" type="checkbox" name="share_photos" value="1" @checked(old('share_photos'))>Disponibilizar estas fotografias ao cliente no portal.</label>
 </div></x-cards.card>
 <x-buttons.button type="submit">Confirmar recebimento</x-buttons.button>
 </form>
@endsection
