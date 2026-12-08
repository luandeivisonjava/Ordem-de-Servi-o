<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Equipments\EquipmentOptionsRequest;
use App\Support\EquipmentOptions;

class EquipmentOptionsController extends Controller
{
    public function customers(EquipmentOptionsRequest $request)
    {
        return response()->json(['options' => EquipmentOptions::customers($request->validated('search'))->map(fn ($customer) => ['id' => $customer->id, 'label' => $customer->name.($customer->document ? ' · '.$customer->document : '')])]);
    }

    public function categories(EquipmentOptionsRequest $request)
    {
        return response()->json(['options' => EquipmentOptions::categories($request->validated('search'), ! $request->boolean('include_inactive'))->map(fn ($category) => ['id' => $category->id, 'label' => $category->name.($category->status->value === 'inactive' ? ' (inativa)' : ''), 'unit' => $category->capacity_unit])]);
    }
}
