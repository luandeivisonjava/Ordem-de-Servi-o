<?php

namespace App\Services\Notifications;

use App\Models\FinancialAccount;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Support\StockQueries;
use Illuminate\Support\Facades\DB;

class OutboxAlerts
{
    public function scan(): int
    {
        $before = NotificationOutbox::count();
        $accounts = FinancialAccount::where('status', '!=', 'cancelled')->whereColumn('settled_cents', '<', 'net_cents')->where('due_on', '<', today());
        foreach ($accounts->lazyById(100) as $account) {
            DB::transaction(function () use ($account) {
                $account = FinancialAccount::lockForUpdate()->find($account->id);
                if ($account?->overdue()) {
                    app(OutboxRecorder::class)->record('overdue:'.$account->id.':'.$account->due_on->toDateString(), 'account_overdue', 'account', $account, null);
                }
            });
        }
        foreach (StockQueries::products(['stock_status' => 'low', 'is_active' => true])->lazyById(100, 'products.id', 'id') as $product) {
            DB::transaction(function () use ($product) {
                $product = Product::lockForUpdate()->find($product->id);
                if ($product && StockQueries::products(['product_id' => $product->id, 'stock_status' => 'low', 'is_active' => true])->exists()) {
                    app(OutboxRecorder::class)->record('stock-low:'.$product->id.':'.today()->toDateString(), 'stock_low', 'product', $product, null);
                }
            });
        }

        return max(0, NotificationOutbox::count() - $before);
    }
}
