<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('name_key', 160)->unique();
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->string('icon', 30)->default('box');
            $table->enum('status', ['active', 'inactive'])->default('active')->index();
            $table->enum('capacity_unit', ['kg', 'l', 'btu', 'other'])->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_categories');
    }
};
