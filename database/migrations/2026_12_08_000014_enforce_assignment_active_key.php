<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // SQL CHECK accepts UNKNOWN: require a non-null active key explicitly.
        $check = '(ended_at IS NULL AND technician_id IS NOT NULL AND active_service_order_id IS NOT NULL AND active_service_order_id = service_order_id) OR (ended_at IS NOT NULL AND active_service_order_id IS NULL)';
        if (DB::getDriverName() === 'sqlite') {
            $expression = preg_replace('/\b(ended_at|technician_id|active_service_order_id|service_order_id)\b/', 'NEW.$1', $check);
            foreach (['INSERT', 'UPDATE'] as $event) {
                DB::unprepared('CREATE TRIGGER assignment_active_key_'.strtolower($event)." BEFORE {$event} ON service_order_assignments WHEN NOT ($expression) BEGIN SELECT RAISE(ABORT, 'Invalid assignment active key'); END");
            }
        } else {
            DB::statement("ALTER TABLE service_order_assignments ADD CONSTRAINT assignment_active_key_check CHECK ($check)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            foreach (['insert', 'update'] as $event) {
                DB::unprepared('DROP TRIGGER IF EXISTS assignment_active_key_'.$event);
            }
        } elseif (str_contains(strtolower(DB::selectOne('SELECT VERSION() AS version')->version), 'mariadb')) {
            DB::statement('ALTER TABLE service_order_assignments DROP CONSTRAINT assignment_active_key_check');
        } else {
            DB::statement('ALTER TABLE service_order_assignments DROP CHECK assignment_active_key_check');
        }
    }
};
