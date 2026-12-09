<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communication_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('operational_email')->default(true);
            $table->boolean('nonessential_email')->default(false);
            $table->timestamps();
        });
        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event_key', 160);
            $table->string('event_type', 40);
            $table->string('channel', 16)->default('email');
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('service_order_id');
            $table->json('context');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('total_attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('dispatched_at')->nullable();
            $table->uuid('lease_token')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('transmitting_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('last_error', 50)->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->unsignedBigInteger('retried_by')->nullable();
            $table->timestamp('retried_at')->nullable();
            $table->timestamps();
            $table->unique(['event_key', 'recipient_id', 'channel'], 'email_event_recipient_channel_unique');
            $table->index(['status', 'available_at', 'dispatched_at'], 'email_pending_index');
            $table->index(['status', 'locked_until'], 'email_lease_index');
        });
        Schema::create('email_delivery_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('email_delivery_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 30);
            $table->string('error_code', 50)->nullable();
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unique(['email_delivery_id', 'number']);
        });
        Schema::create('email_delivery_actions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('email_delivery_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->boolean('duplicate_risk_acknowledged')->default(false);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_delivery_actions');
        Schema::dropIfExists('email_delivery_attempts');
        Schema::dropIfExists('email_deliveries');
        Schema::dropIfExists('communication_preferences');
    }
};
