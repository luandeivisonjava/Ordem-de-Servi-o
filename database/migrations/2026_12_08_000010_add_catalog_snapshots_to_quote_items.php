<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_order_quote_items', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('catalog_code_snapshot', 50)->nullable();
            $table->string('item_name_snapshot')->nullable();
            $table->text('item_description_snapshot')->nullable();
            $table->string('unit_of_measure_snapshot', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_order_quote_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['catalog_code_snapshot', 'item_name_snapshot', 'item_description_snapshot', 'unit_of_measure_snapshot']);
        });
    }
};
