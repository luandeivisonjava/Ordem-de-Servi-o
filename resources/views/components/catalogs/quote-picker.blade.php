@props(['index','row'])
@php
 $serviceId=is_scalar($row['service_id'] ?? null)?$row['service_id']:'';
 $productId=is_scalar($row['product_id'] ?? null)?$row['product_id']:'';
@endphp
<div class="space-y-3 sm:col-span-2" data-catalog-picker>
 <input type="hidden" name="items[{{ $index }}][service_id]" value="{{ $serviceId }}" data-catalog-service>
 <input type="hidden" name="items[{{ $index }}][product_id]" value="{{ $productId }}" data-catalog-product>
 <label class="block text-sm">Origem do item<select class="form-control mt-2" data-catalog-kind><option value="custom" @selected(!$serviceId && !$productId)>Item personalizado</option><option value="services" @selected($serviceId)>Catálogo de serviços</option><option value="products" @selected($productId)>Catálogo de produtos</option></select></label>
 <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto]" data-catalog-search-controls><label class="block text-sm">Pesquisar código ou nome<input type="search" class="form-control mt-2" maxlength="100" data-catalog-search></label><button type="button" class="self-end rounded-lg border border-secondary px-4 py-2.5 text-sm text-blue-300" data-catalog-search-button>Pesquisar catálogo</button></div>
 <label class="block text-sm" data-catalog-results-label>Item ativo<select class="form-control mt-2" data-catalog-results><option value="">{{ $serviceId || $productId ? 'Item vinculado. Pesquise para substituir.' : 'Pesquise e selecione um item' }}</option></select></label>
 <p class="text-xs leading-5 text-muted" data-catalog-feedback aria-live="polite">Itens personalizados continuam disponíveis. A pesquisa de catálogo requer JavaScript.</p>
</div>
