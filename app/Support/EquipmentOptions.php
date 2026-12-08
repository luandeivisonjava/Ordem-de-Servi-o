<?php

namespace App\Support;

use App\Enums\EquipmentStatus;
use App\Models\Customer;
use App\Models\EquipmentCategory;

class EquipmentOptions
{
    public static function customers(?string $search = null)
    {
        return Customer::query()->select('id', 'name', 'document', 'status')->when($search !== null && $search !== '', function ($query) use ($search) {
            $normalized = CustomerData::normalize(['document' => $search])['document'];
            $query->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)])->orWhereRaw("document LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($normalized ?? $search)]));
        })->orderBy('name')->limit(20)->get();
    }

    public static function categories(?string $search = null, bool $activeOnly = true)
    {
        return EquipmentCategory::query()->when($activeOnly, fn ($q) => $q->where('status', EquipmentStatus::Active->value))
            ->when($search !== null && $search !== '', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)]))
            ->orderBy('name')->limit(20)->get();
    }
}
