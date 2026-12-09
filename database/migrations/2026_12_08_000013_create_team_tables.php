<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('access_version')->default(1);
        });
        Schema::table('service_orders', fn (Blueprint $table) => $table->unsignedInteger('assignment_version')->default(0));
        Schema::create('team_security_locks', function (Blueprint $table) {
            $table->string('name')->primary();
        });
        DB::table('team_security_locks')->insert(['name' => 'accounts']);
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('employee_code', 50)->unique();
            $table->string('mobile', 30)->nullable();
            $table->string('job_title', 150)->nullable();
            $table->string('department', 150)->nullable();
            $table->date('hire_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });
        Schema::create('technician_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->restrictOnDelete();
            $table->text('technical_description')->nullable();
            $table->unsignedInteger('service_capacity')->nullable();
            $table->boolean('is_available')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('technical_specialties', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_key')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('technician_specialty', function (Blueprint $table) {
            $table->foreignId('technician_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('technical_specialty_id')->constrained()->restrictOnDelete();
            $table->primary(['technician_profile_id', 'technical_specialty_id']);
        });
        Schema::create('service_order_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('previous_technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedBigInteger('active_service_order_id')->nullable()->unique();
            $table->text('notes');
            $table->boolean('availability_override')->default(false);
            $table->string('source', 20)->default('assignment');
            $table->index(['service_order_id', 'started_at', 'id'], 'assignment_timeline_index');
        });
        Schema::create('team_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('performed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 40);
            $table->text('reason');
            $table->json('snapshot');
            $table->timestamp('created_at');
        });
        // Reference records for real existing internal accounts; no invented professional data.
        DB::table('users')->where('role', '!=', 'customer')->orderBy('id')->each(function ($user) {
            $employee = DB::table('employees')->insertGetId(['user_id' => $user->id, 'employee_code' => 'USR-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            if ($user->role === 'technician') {
                DB::table('technician_profiles')->insert(['employee_id' => $employee, 'is_available' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('team_histories')->insert(['user_id' => $user->id, 'event' => 'legacy_reference', 'reason' => 'Referência da conta interna existente; dados profissionais não informados.', 'snapshot' => json_encode(['name' => $user->name, 'role' => $user->role, 'employee_code' => 'USR-'.str_pad((string) $user->id, 6, '0', STR_PAD_LEFT)]), 'created_at' => now()]);
        });
        DB::table('service_orders')->whereNotNull('assigned_technician_id')->orderBy('id')->each(function ($order) {
            DB::table('service_order_assignments')->insert(['service_order_id' => $order->id, 'technician_id' => $order->assigned_technician_id, 'started_at' => $order->created_at, 'active_service_order_id' => $order->id, 'source' => 'legacy_reference', 'notes' => 'Responsável conhecido na implantação. Data de abertura é referência e não comprova a data real da atribuição.']);
        });
        foreach (['team_histories', 'service_order_assignments'] as $table) {
            DB::unprepared(DB::getDriverName() === 'sqlite'
                ? "CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} BEGIN SELECT RAISE(ABORT, 'Immutable team history'); END"
                : "CREATE TRIGGER {$table}_no_delete BEFORE DELETE ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable team history'");
        }
        DB::unprepared(DB::getDriverName() === 'sqlite'
            ? "CREATE TRIGGER team_histories_no_update BEFORE UPDATE ON team_histories BEGIN SELECT RAISE(ABORT, 'Immutable team history'); END"
            : "CREATE TRIGGER team_histories_no_update BEFORE UPDATE ON team_histories FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Immutable team history'");
        $check = '(technician_id IS NOT NULL AND ended_at IS NULL AND active_service_order_id = service_order_id) OR (ended_at IS NOT NULL AND active_service_order_id IS NULL)';
        if (DB::getDriverName() === 'sqlite') {
            $expression = preg_replace('/\b(technician_id|ended_at|active_service_order_id|service_order_id)\b/', 'NEW.$1', $check);
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared('CREATE TRIGGER assignment_valid_'.strtolower($event)." BEFORE {$event} ON service_order_assignments WHEN NOT ({$expression}) BEGIN SELECT RAISE(ABORT, 'Invalid assignment interval'); END");
            }
        } else {
            DB::statement("ALTER TABLE service_order_assignments ADD CONSTRAINT assignment_interval_check CHECK ($check)");
        }
        $columns = ['id', 'service_order_id', 'previous_technician_id', 'technician_id', 'assigned_by', 'started_at', 'notes', 'availability_override', 'source'];
        $same = implode(' AND ', array_map(fn ($column) => DB::getDriverName() === 'sqlite' ? "OLD.{$column} IS NEW.{$column}" : "OLD.{$column} <=> NEW.{$column}", $columns));
        $allowed = "OLD.ended_at IS NULL AND NEW.ended_at IS NOT NULL AND NEW.active_service_order_id IS NULL AND NEW.ended_at >= OLD.started_at AND ($same)";
        DB::unprepared(DB::getDriverName() === 'sqlite'
            ? "CREATE TRIGGER assignment_immutable_update BEFORE UPDATE ON service_order_assignments WHEN NOT ($allowed) BEGIN SELECT RAISE(ABORT, 'Assignment history is immutable'); END"
            : "CREATE TRIGGER assignment_immutable_update BEFORE UPDATE ON service_order_assignments FOR EACH ROW BEGIN IF NOT ($allowed) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Assignment history is immutable'; END IF; END");
    }

    public function down(): void
    {
        foreach (['team_histories', 'service_order_assignments', 'technician_specialty', 'technical_specialties', 'technician_profiles', 'employees', 'team_security_locks'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('service_orders', fn (Blueprint $table) => $table->dropColumn('assignment_version'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_active', 'access_version']));
    }
};
