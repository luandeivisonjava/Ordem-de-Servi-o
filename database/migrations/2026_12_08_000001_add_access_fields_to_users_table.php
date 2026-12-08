<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Existing users receive the least privileged profile.
            $table->enum('role', ['admin', 'attendant', 'technician', 'finance', 'viewer', 'customer'])->default('customer')->index();
            $table->string('document', 14)->nullable()->unique();
            $table->string('phone', 11)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['document']);
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'document', 'phone']);
        });
    }
};
