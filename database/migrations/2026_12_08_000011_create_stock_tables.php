<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('quantity_on_hand', 14, 3)->default(0);
            $table->decimal('quantity_reserved', 14, 3)->default(0);
            $table->decimal('minimum_quantity', 14, 3)->nullable();
            $table->timestamps();
        });
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_quote_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('quantity_consumed', 14, 3)->default(0);
            $table->decimal('quantity_released', 14, 3)->default(0);
            $table->string('status', 30)->default('active');
            $table->foreignId('reserved_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('released_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['service_order_id', 'status']);
            $table->index(['product_id', 'status']);
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 40);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 12, 2)->nullable();
            $table->decimal('total_cost', 14, 2)->nullable();
            $table->foreignId('service_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('stock_reservation_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('original_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('document_number', 100)->nullable();
            $table->string('product_code_snapshot', 50);
            $table->string('product_name_snapshot');
            $table->string('unit_of_measure_snapshot', 10);
            $table->text('description');
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->string('operation_key', 100)->unique();
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->index(['product_id', 'occurred_at', 'id']);
            $table->index(['service_order_id', 'movement_type']);
            $table->index(['movement_type', 'occurred_at']);
        });
        $checks = [
            'stock_balances' => 'quantity_on_hand >= 0 AND quantity_reserved >= 0 AND quantity_reserved <= quantity_on_hand AND (minimum_quantity IS NULL OR minimum_quantity >= 0)',
            'stock_reservations' => 'quantity > 0 AND quantity_consumed >= 0 AND quantity_released >= 0 AND quantity_consumed + quantity_released <= quantity',
            'stock_movements' => 'quantity > 0 AND (unit_cost IS NULL OR unit_cost >= 0) AND (total_cost IS NULL OR total_cost >= 0)',
        ];
        foreach ($checks as $table => $check) {
            if (DB::getDriverName() === 'sqlite') {
                $columns = $table === 'stock_balances' ? ['quantity_on_hand', 'quantity_reserved', 'minimum_quantity'] : ($table === 'stock_reservations' ? ['quantity_consumed', 'quantity_released', 'quantity'] : ['quantity', 'unit_cost', 'total_cost']);
                usort($columns, fn ($a, $b) => strlen($b) <=> strlen($a));
                $expression = preg_replace_callback('/\b('.implode('|', $columns).')\b/', fn ($match) => 'NEW.'.$match[0], $check);
                foreach (['INSERT', 'UPDATE'] as $event) {
                    DB::unprepared("CREATE TRIGGER {$table}_valid_".strtolower($event)." BEFORE {$event} ON {$table} WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, 'Invalid stock quantities'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_quantities_check CHECK ({$check})");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('stock_balances');
    }
};
