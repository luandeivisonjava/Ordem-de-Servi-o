<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_key');
            $table->string('type', 20);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['type', 'name_key']);
        });
        Schema::create('financial_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->foreignId('customer_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('service_order_quote_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('financial_category_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->string('counterparty_snapshot');
            $table->unsignedBigInteger('original_cents');
            $table->unsignedBigInteger('discount_cents')->default(0);
            $table->unsignedBigInteger('addition_cents')->default(0);
            $table->unsignedBigInteger('net_cents');
            $table->unsignedBigInteger('settled_cents')->default(0);
            $table->date('issued_on');
            $table->date('due_on');
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('operation_key', 100)->unique();
            $table->char('request_hash', 64);
            $table->timestamps();
            $table->index(['type', 'status', 'due_on']);
        });
        Schema::create('financial_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('financial_entries')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('amount_cents');
            $table->string('payment_method', 30);
            $table->string('transaction_reference', 150)->nullable();
            $table->text('notes');
            $table->dateTime('occurred_at');
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->string('operation_key', 100)->unique();
            $table->char('request_hash', 64);
            $table->string('account_description_snapshot');
            $table->string('counterparty_snapshot');
            $table->string('category_snapshot');
            $table->string('receipt_path')->nullable();
            $table->string('receipt_mime', 50)->nullable();
            $table->timestamps();
            $table->index(['occurred_at', 'id']);
        });
        Schema::create('financial_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_entry_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->string('event', 30);
            $table->text('description');
            $table->json('snapshot');
            $table->timestamp('created_at');
        });
        $checks = [
            'financial_accounts' => ["type IN ('receivable','payable') AND original_cents > 0 AND original_cents <= 99999999999999 AND discount_cents >= 0 AND discount_cents <= original_cents AND addition_cents >= 0 AND net_cents = original_cents - discount_cents + addition_cents AND net_cents <= 99999999999999 AND settled_cents >= 0 AND settled_cents <= net_cents AND (type != 'receivable' OR customer_id IS NOT NULL) AND (type = 'receivable' OR service_order_id IS NULL) AND status IN ('pending','partially_paid','paid','cancelled')", ['type', 'original_cents', 'discount_cents', 'addition_cents', 'net_cents', 'settled_cents', 'customer_id', 'service_order_id', 'status']],
            'financial_entries' => ["amount_cents > 0 AND amount_cents <= 99999999999999 AND kind IN ('settlement','reversal') AND ((kind='settlement' AND reversal_of_id IS NULL) OR (kind='reversal' AND reversal_of_id IS NOT NULL))", ['amount_cents', 'kind', 'reversal_of_id']],
        ];
        foreach ($checks as $table => [$check,$columns]) {
            if (DB::getDriverName() === 'sqlite') {
                $expression = preg_replace_callback('/\b('.implode('|', $columns).')\b/', fn ($m) => 'NEW.'.$m[0], $check);
                foreach (['INSERT', 'UPDATE'] as $event) {
                    DB::unprepared("CREATE TRIGGER {$table}_valid_".strtolower($event)." BEFORE {$event} ON {$table} WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, 'Invalid financial values'); END");
                }
            } else {
                DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_values_check CHECK ({$check})");
            }
        }
        foreach (['financial_entries', 'financial_histories'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $event) {
                $name = $table.'_immutable_'.strtolower($event);
                DB::unprepared(DB::getDriverName() === 'sqlite'
                    ? "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} BEGIN SELECT RAISE(ABORT, 'Financial ledger is immutable'); END"
                    : "CREATE TRIGGER {$name} BEFORE {$event} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Financial ledger is immutable'");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_histories');
        Schema::dropIfExists('financial_entries');
        Schema::dropIfExists('financial_accounts');
        Schema::dropIfExists('financial_categories');
    }
};
