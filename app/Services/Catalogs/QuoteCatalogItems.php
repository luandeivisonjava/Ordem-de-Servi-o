<?php

namespace App\Services\Catalogs;

use App\Models\Product;
use App\Models\Service;
use Illuminate\Validation\ValidationException;

class QuoteCatalogItems
{
    public function resolve(array $items): array
    {
        foreach ($items as $item) {
            $service = ! empty($item['service_id']);
            $product = ! empty($item['product_id']);
            if (($service && $product) || ($service && $item['item_type'] !== 'service') || ($product && $item['item_type'] !== 'part')) {
                throw ValidationException::withMessages(['items' => 'O vínculo do catálogo deve corresponder ao tipo do item e ser único.']);
            }
        }
        // Stable lock order prevents two orders selecting the same catalog items in reverse order.
        $services = Service::whereIn('id', array_filter(array_column($items, 'service_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $products = Product::whereIn('id', array_filter(array_column($items, 'product_id')))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $resolved = [];
        foreach ($items as $item) {
            $record = ! empty($item['service_id']) ? $services->get($item['service_id']) : (! empty($item['product_id']) ? $products->get($item['product_id']) : null);
            if ((! empty($item['service_id']) || ! empty($item['product_id'])) && (! $record || ! $record->is_active)) {
                throw ValidationException::withMessages(['items' => 'Selecione somente serviços e produtos ativos e existentes.']);
            }
            $isService = $record instanceof Service;
            $snapshot = [
                'service_id' => $isService ? $record->id : null, 'product_id' => $record instanceof Product ? $record->id : null,
                'catalog_code_snapshot' => $record?->code, 'item_name_snapshot' => $record?->name ?? $item['description'],
                'item_description_snapshot' => $record?->description, 'unit_of_measure_snapshot' => $record instanceof Product ? $record->unit_of_measure->value : null,
            ];
            $resolved[] = [
                'item_type' => $item['item_type'], 'description' => $record?->name ?? $item['description'], 'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'] ?? ($isService ? $record->price : $record?->sale_price), ...$snapshot,
            ];
        }

        return $resolved;
    }
}
