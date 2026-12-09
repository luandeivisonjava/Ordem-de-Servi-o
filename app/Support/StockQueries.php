<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;

class StockQueries
{
    public static function responsibleUsers(User $user)
    {
        return User::where('role', '!=', 'customer')->when($user->role === UserRole::Technician, fn ($q) => $q->where(fn ($q) => $q->whereKey($user->id)
            ->orWhereIn('users.id', self::scoped(StockMovement::query(), $user)->select('performed_by'))));
    }

    public static function scoped($query, User $user)
    {
        if ($user->role === UserRole::Technician) {
            $query->where(fn ($q) => $q->whereNull('service_order_id')->orWhereHas('serviceOrder', fn ($q) => $q->where('assigned_technician_id', $user->id)));
        }

        return $query;
    }

    public static function products(array $filters)
    {
        $query = Product::leftJoin('stock_balances', 'products.id', '=', 'stock_balances.product_id')->select('products.*')
            ->selectRaw('COALESCE(stock_balances.quantity_on_hand,0) AS stock_on_hand, COALESCE(stock_balances.quantity_reserved,0) AS stock_reserved, COALESCE(stock_balances.quantity_on_hand,0)-COALESCE(stock_balances.quantity_reserved,0) AS stock_available, stock_balances.minimum_quantity AS stock_minimum')
            ->withCasts(['stock_on_hand' => 'decimal:3', 'stock_reserved' => 'decimal:3', 'stock_available' => 'decimal:3', 'stock_minimum' => 'decimal:3']);
        if (! empty($filters['search'])) {
            $term = EquipmentFields::literalSearch($filters['search']);
            $query->where(fn ($q) => $q->whereRaw("products.name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("products.code LIKE ? ESCAPE '!'", [$term]));
        }
        foreach (['product_id' => 'products.id', 'category_id' => 'product_category_id', 'is_active' => 'products.is_active'] as $input => $field) {
            if (isset($filters[$input])) {
                $query->where($field, $filters[$input]);
            }
        }
        $available = 'COALESCE(stock_balances.quantity_on_hand,0)-COALESCE(stock_balances.quantity_reserved,0)';
        match ($filters['stock_status'] ?? null) {
            'zero' => $query->whereRaw('COALESCE(stock_balances.quantity_on_hand,0)=0'),'low' => $query->whereNotNull('stock_balances.minimum_quantity')->whereRaw("{$available}<=stock_balances.minimum_quantity"),'reserved' => $query->where('stock_balances.quantity_reserved', '>', 0),'available' => $query->whereRaw("{$available}>0"),default => null
        };

        return $query;
    }

    public static function movements(User $user, array $filters = [])
    {
        $query = self::scoped(StockMovement::query(), $user);
        if (! empty($filters['order_number'])) {
            $query->whereHas('serviceOrder', fn ($q) => $q->whereRaw("order_number LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($filters['order_number'])]));
        }
        foreach (['product_id', 'service_order_id', 'performed_by', 'movement_type'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $query->where('occurred_at', '>=', $filters['from'].' 00:00:00');
        }if (! empty($filters['until'])) {
            $query->where('occurred_at', '<=', $filters['until'].' 23:59:59');
        }

        return $query->with(['performedBy:id,name', 'serviceOrder:id,order_number']);
    }

    public static function productData(User $user, Product $product): array
    {
        return ['stockProduct' => $product->load('stockBalance'),
            'stockMovements' => self::movements($user, ['product_id' => $product->id])->latest('id')->paginate(10, ['*'], 'stock_page'),
            'stockReservations' => self::scoped(StockReservation::where('product_id', $product->id), $user)->with(['serviceOrder:id,order_number', 'product:id,name,code,unit_of_measure', 'reservedBy:id,name'])->latest('id')->paginate(10, ['*'], 'reservation_page')];
    }

    public static function orderData(User $user, ServiceOrder $order): array
    {
        $search = request()->validate(['stock_search' => ['nullable', 'string', 'max:100']])['stock_search'] ?? '';

        return ['materialReservations' => $order->stockReservations()->with(['product:id,name,code,unit_of_measure,is_active', 'reservedBy:id,name', 'serviceOrder:id,order_number'])->latest('id')->paginate(10, ['*'], 'material_page'),
            'materialMovements' => self::movements($user, ['service_order_id' => $order->id])->latest('id')->paginate(10, ['*'], 'material_history_page'),
            'materialConsumptions' => $order->stockMovements()->where('movement_type', 'service_order_consumption')->with('returns')->latest('id')->paginate(10, ['*'], 'consumption_page'),
            'stockProducts' => Product::where('is_active', true)->when($search !== '', fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [EquipmentFields::literalSearch($search)]))->orderBy('name')->limit(50)->get(['id', 'name', 'code', 'unit_of_measure'])];
    }
}
