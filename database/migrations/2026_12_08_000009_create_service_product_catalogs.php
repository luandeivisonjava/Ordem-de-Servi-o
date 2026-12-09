<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['service_categories', 'product_categories'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('name_key', 160)->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->constrained()->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('name')->index();
            $table->text('description')->nullable();
            $table->unsignedInteger('estimated_duration_minutes')->nullable();
            $table->decimal('price', 12, 2);
            $table->decimal('reference_cost', 12, 2)->nullable();
            $table->unsignedInteger('warranty_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'created_at', 'id']);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_category_id')->constrained()->restrictOnDelete();
            $table->string('code', 50)->unique();
            $table->string('barcode', 100)->nullable()->unique();
            $table->string('name')->index();
            $table->text('description')->nullable();
            $table->string('brand', 100)->nullable()->index();
            $table->string('model', 100)->nullable();
            $table->string('unit_of_measure', 10);
            $table->decimal('reference_cost', 12, 2);
            $table->decimal('sale_price', 12, 2);
            $table->unsignedInteger('warranty_days')->nullable();
            $table->text('technical_specifications')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['products', 'services', 'product_categories', 'service_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
