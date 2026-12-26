<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use Illuminate\Support\Facades\DB;

/**
 * Every number comes from a locked counter inside the caller's transaction,
 * so a failed save gives the number back and the row never has a gap.
 */
class FiscalNumbers
{
    /**
     * Next invoice or credit note number. Stripe test payments use their own row.
     * A credit note says itself if its invoice was a test, because Stripe may be live by then.
     */
    public function next(?bool $test = null): string
    {
        return $test ?? CompanySetting::testMode()
            ? 'T'.$this->take('documents_test', 9)
            : $this->take('documents', 10);
    }

    public function nextProforma(): string
    {
        return CompanySetting::testMode()
            ? 'PF-T'.$this->take('proformas_test', 7)
            : 'PF-'.$this->take('proformas', 8);
    }

    private function take(string $name, int $length): string
    {
        DB::table('fiscal_counters')->insertOrIgnore(['name' => $name, 'last_number' => 0]);
        $row = DB::table('fiscal_counters')->where('name', $name)->lockForUpdate()->first();
        $next = (int) $row->last_number + 1;
        DB::table('fiscal_counters')->where('name', $name)->update(['last_number' => $next]);

        return str_pad((string) $next, $length, '0', STR_PAD_LEFT);
    }
}
