<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_order_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedBigInteger('last_number')->default(0);
        });
        Schema::create('service_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('equipment_id')->constrained('equipments')->restrictOnDelete();
            $table->foreignId('assigned_technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->string('service_type', 30);
            $table->string('priority', 20)->default('normal');
            $table->string('status', 30)->default('open');
            $table->unsignedInteger('quality_cycle')->default(0);
            $table->text('reported_problem');
            foreach (['initial_observations', 'technical_diagnosis', 'solution_description', 'internal_notes', 'final_result', 'completion_notes', 'delivery_notes'] as $field) {
                $table->text($field)->nullable();
            }
            foreach (['estimated_completion_at', 'received_at', 'started_at', 'completed_at', 'delivered_at'] as $field) {
                $table->dateTime($field)->nullable();
            }
            $table->foreignId('completed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('delivery_recipient')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at', 'id']);
            $table->index(['assigned_technician_id', 'status']);
            $table->index(['customer_id', 'created_at']);
            $table->index(['priority', 'created_at']);
        });
        Schema::create('service_order_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('received_at');
            $table->text('physical_condition');
            $table->text('functional_condition');
            foreach (['reported_accessories', 'appearance_notes', 'customer_observations'] as $field) {
                $table->text($field)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('service_order_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('original_name');
            $table->string('file_path')->unique();
            $table->string('mime_type', 50);
            $table->unsignedBigInteger('file_size');
            $table->string('photo_type', 30)->default('intake');
            $table->text('description')->nullable();
            $table->dateTime('captured_at')->nullable();
            $table->boolean('customer_visible')->default(false);
            $table->timestamps();
        });
        Schema::create('service_order_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();
            foreach (['identified_problem', 'diagnosis', 'probable_cause', 'recommended_services', 'required_parts', 'technical_notes'] as $field) {
                $table->text($field)->nullable();
            }
            $table->boolean('customer_visible')->default(false);
            $table->dateTime('assessed_at');
            $table->timestamps();
        });
        Schema::create('service_order_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version');
            foreach (['subtotal', 'discount', 'total'] as $field) {
                $table->decimal($field, 14, 2);
            }
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('decision_notes')->nullable();
            $table->timestamps();
            $table->unique(['service_order_id', 'version']);
        });
        Schema::create('service_order_quote_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_quote_id')->constrained()->restrictOnDelete();
            $table->string('item_type', 20);
            $table->string('description');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('total', 14, 2);
            $table->timestamps();
        });
        Schema::create('service_order_work_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('technician_id')->constrained('users')->restrictOnDelete();
            $table->text('description');
            $table->dateTime('work_started_at');
            $table->dateTime('work_finished_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('service_order_quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('checked_by')->constrained('users')->restrictOnDelete();
            $table->text('procedures');
            $table->unsignedInteger('quality_cycle');
            $table->string('result', 20);
            $table->text('notes')->nullable();
            $table->dateTime('checked_at');
            $table->timestamps();
        });
        Schema::create('service_order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->string('event_type', 40);
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['service_order_id', 'created_at', 'id'], 'service_order_history_timeline_index');
        });
    }

    public function down(): void
    {
        foreach (['service_order_status_histories', 'service_order_quality_checks', 'service_order_work_logs', 'service_order_quote_items', 'service_order_quotes', 'service_order_assessments', 'service_order_photos', 'service_order_receipts', 'service_orders', 'service_order_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
