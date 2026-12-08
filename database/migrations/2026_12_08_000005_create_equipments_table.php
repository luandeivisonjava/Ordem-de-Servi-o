<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('brand', 100)->nullable();
            $table->string('model', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->string('asset_tag', 100)->nullable();
            $table->enum('voltage', ['110v', '127v', '220v', 'dual', 'not_applicable'])->nullable();
            $table->decimal('capacity', 12, 3)->nullable();
            $table->enum('capacity_unit', ['kg', 'l', 'btu', 'other'])->nullable();
            $table->decimal('power', 12, 2)->nullable();
            $table->decimal('screen_size', 6, 2)->nullable();
            $table->string('color', 80)->nullable();
            $table->text('description')->nullable();
            $table->text('accessories')->nullable();
            $table->json('technical_specifications')->nullable();
            $table->text('condition_notes')->nullable();
            $table->date('purchase_date')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->unique(['customer_id', 'serial_number']);
            $table->index(['status', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipments');
    }
};
