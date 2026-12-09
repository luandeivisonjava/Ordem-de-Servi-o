<?php

namespace App\Support\Reports;

use Illuminate\Support\Facades\DB;

class AssignmentEvidence
{
    public static function forEvent(string $date)
    {
        $reference = $date === 'completed_at' ? 'completed_assignment_id' : 'delivered_assignment_id';

        return DB::table('service_order_assignments as h')->whereColumn('h.service_order_id', 'o.id')->whereNotNull('h.technician_id')
            ->where(function ($q) use ($date, $reference) {
                $q->whereColumn('h.id', 'o.'.$reference)->orWhere(function ($q) use ($date, $reference) {
                    $q->where('h.source', 'assignment')->whereNull('o.'.$reference)->whereColumn('h.started_at', '<', 'o.'.$date)->where(fn ($q) => $q->whereNull('h.ended_at')->orWhereColumn('h.ended_at', '>', 'o.'.$date))
                        ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('service_order_assignments as b')->whereColumn('b.service_order_id', 'o.id')->where(fn ($q) => $q->whereColumn('b.started_at', 'o.'.$date)->orWhereColumn('b.ended_at', 'o.'.$date)));
                });
            });
    }
}
