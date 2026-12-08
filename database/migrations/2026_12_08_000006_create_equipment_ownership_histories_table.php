<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_ownership_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipments')->restrictOnDelete();
            $table->foreignId('previous_customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('new_customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('transferred_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->enum('event_type', ['initial_registration', 'transfer']);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['equipment_id', 'created_at', 'id'], 'equipment_ownership_timeline_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_ownership_histories');
    }
};
