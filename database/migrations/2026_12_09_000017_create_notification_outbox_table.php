<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event_key', 160);
            $table->string('event_type', 50);
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id');
            $table->json('context');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('total_attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('dispatched_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 50)->nullable();
            $table->string('outcome', 50)->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->unsignedBigInteger('retried_by')->nullable();
            $table->timestamp('retried_at')->nullable();
            $table->timestamps();
            $table->unique(['event_key', 'recipient_id']);
            $table->index(['status', 'available_at', 'dispatched_at'], 'outbox_pending_index');
            $table->index(['status', 'locked_until'], 'outbox_lease_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_outbox');
    }
};
