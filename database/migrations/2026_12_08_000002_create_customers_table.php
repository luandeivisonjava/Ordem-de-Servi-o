<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->enum('type', ['individual', 'company'])->default('individual');
            $table->string('name');
            // Nullable only to preserve older accounts without a document during backfill.
            $table->string('document', 14)->nullable()->unique();
            $table->string('email')->nullable()->index();
            $table->string('phone', 11)->nullable();
            $table->string('whatsapp', 11)->nullable();
            $table->string('zip_code', 8)->nullable();
            $table->string('address')->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('complement', 100)->nullable();
            $table->string('neighborhood', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 2)->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();
            $table->index(['created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
