<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;

class FiscalNumbers
{
    public function next(): string
    {
        $row = DB::table('fiscal_counters')->where('name', 'documents')->lockForUpdate()->first();

        if (! $row) {
            DB::table('fiscal_counters')->insert(['name' => 'documents', 'last_number' => 0]);
            $last = 0;
        } else {
            $last = (int) $row->last_number;
        }

        $next = $last + 1;
        DB::table('fiscal_counters')->where('name', 'documents')->update(['last_number' => $next]);

        return str_pad((string) $next, 10, '0', STR_PAD_LEFT);
    }
}
