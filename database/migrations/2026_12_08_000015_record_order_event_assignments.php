<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->foreignId('completed_assignment_id')->nullable()->constrained('service_order_assignments')->restrictOnDelete();
            $table->foreignId('delivered_assignment_id')->nullable()->constrained('service_order_assignments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completed_assignment_id');
            $table->dropConstrainedForeignId('delivered_assignment_id');
        });
    }
};
