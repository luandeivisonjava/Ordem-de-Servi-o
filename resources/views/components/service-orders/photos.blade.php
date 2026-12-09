@props(['photos'])
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
 @forelse($photos as $photo)
 <figure class="overflow-hidden rounded-xl border border-secondary"><a href="{{ route('service-order-photos.show',$photo) }}" target="_blank" rel="noopener"><img class="aspect-[4/3] w-full object-contain bg-secondary" src="{{ route('service-order-photos.show',$photo) }}" alt="{{ $photo->description ?: 'Condição do equipamento no recebimento' }}" loading="lazy"></a><figcaption class="space-y-2 p-4 text-sm"><p class="break-words text-muted">{{ $photo->description ?: 'Fotografia de recebimento.' }}</p><a class="text-blue-300" href="{{ route('service-order-photos.show',[$photo,'download'=>1]) }}">Baixar original</a></figcaption></figure>
 @empty<p class="text-sm text-muted">Nenhuma fotografia disponível para consulta.</p>@endforelse
</div>
