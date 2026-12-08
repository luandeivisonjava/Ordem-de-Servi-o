<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('equipments')->orderBy('id')->lockForUpdate()->chunkById(200, function ($equipments) {
                foreach ($equipments as $equipment) {
                    if (DB::table('equipment_ownership_histories')->where('equipment_id', $equipment->id)->exists()) {
                        continue;
                    }
                    DB::table('equipment_ownership_histories')->insert([
                        'equipment_id' => $equipment->id,
                        'previous_customer_id' => null,
                        'new_customer_id' => $equipment->customer_id,
                        'transferred_by' => null,
                        'event_type' => 'initial_registration',
                        'notes' => 'Registro inicial de referência reconstruído com o proprietário atual. A data de cadastro do equipamento é apenas uma referência e não comprova aquisição ou transferência real.',
                        'created_at' => $equipment->created_at,
                        'updated_at' => $equipment->created_at,
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        // Reconstructed history must not be erased by a data rollback.
    }
};
