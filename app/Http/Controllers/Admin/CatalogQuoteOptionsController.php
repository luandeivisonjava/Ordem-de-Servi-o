<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceOrder;
use App\Support\Catalog;
use App\Support\EquipmentFields;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CatalogQuoteOptionsController extends Controller
{
    public function __invoke(Request $request, ServiceOrder $serviceOrder)
    {
        Gate::authorize('quote', $serviceOrder);
        $data = $request->validate(['kind' => ['required', Rule::in(['services', 'products'])], 'search' => ['nullable', 'string', 'max:100']]);
        $catalog = Catalog::definition($data['kind']);
        $items = $catalog['model']::where('is_active', true)->when(! empty($data['search']), fn ($q) => $q->where(fn ($q) => $q
            ->whereRaw("code LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($data['search'])])->orWhereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($data['search'])])))
            ->orderBy('name')->limit(20)->get();

        return response()->json(['options' => $items->map(fn ($item) => [
            'id' => $item->id, 'code' => $item->code, 'name' => $item->name, 'description' => $item->description,
            'unit' => $data['kind'] === 'products' ? $item->unit_of_measure->value : null, 'unit_price' => $item->getAttribute($catalog['priceField']),
            'item_type' => $data['kind'] === 'services' ? 'service' : 'part',
        ])]);
    }
}
