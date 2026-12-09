<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ReportRows
{
    public static function iterate(ReportTable $table): \Generator
    {
        if (! $table->cursorKeys) {
            throw new \LogicException('Report cursor keys required.');
        }
        $base = DB::query()->fromSub((clone $table->query)->reorder(), 'report_rows');
        $identity = array_key_exists('_report_id', $table->cursorKeys) ? '_report_id' : array_key_first($table->cursorKeys);
        $ceiling = (clone $base)->max($identity);
        if ($ceiling === null) {
            return;
        }
        $base->where($identity, '<=', $ceiling);
        $last = null;
        do {
            $q = clone $base;
            if ($last) {
                $q->where(function ($q) use ($table, $last) {
                    $previous = [];
                    foreach ($table->cursorKeys as $key => $direction) {
                        $q->orWhere(function ($q) use ($previous, $key, $direction, $last) {
                            foreach ($previous as $field) {
                                $q->where($field, $last->$field);
                            }
                            $q->where($key, $direction === 'asc' ? '>' : '<', $last->$key);
                        });
                        $previous[] = $key;
                    }
                });
            }
            foreach ($table->cursorKeys as $key => $direction) {
                $q->orderBy($key, $direction);
            }
            $rows = $q->limit(500)->get();
            foreach ($rows as $row) {
                yield $row;
                $last = $row;
            }
        } while ($rows->count() === 500);
    }
}
