<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('users')->select(['id', 'name', 'document', 'email', 'phone', 'created_at', 'updated_at'])->where('role', 'customer')->orderBy('id')->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    if (DB::table('customers')->where('user_id', $user->id)->exists()) {
                        continue;
                    }
                    // No automatic merging of accounts or deletion of legacy fields.
                    DB::table('customers')->insert([
                        'user_id' => $user->id,
                        'type' => strlen($user->document ?? '') === 14 ? 'company' : 'individual',
                        'name' => $user->name, 'document' => $user->document,
                        'email' => $user->email, 'phone' => $user->phone, 'status' => 'active',
                        'created_at' => $user->created_at, 'updated_at' => $user->updated_at,
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        // Imported business records must never be removed by a data rollback.
    }
};
