<?php

namespace App\Services\Checkout;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Order numbers "KM-AAMMJJ-XXXX" (F-052): the date of the order, then its rank among all the orders of the site
 * (KM-261026-0011 is the 11th order ever placed, whatever its day or payment). The counter is one row of
 * order_number_sequences, incremented under a row lock so that simultaneous orders never get the same number.
 * Meant to run inside the order transaction.
 */
class OrderNumberGenerator
{
    /** Key of the site-wide counter row (the table once held one counter per day). */
    public const COUNTER = '1970-01-01';

    public function next(?Carbon $at = null): string
    {
        $value = DB::transaction(function (): int {
            $sequence = DB::table('order_number_sequences')->where('day', self::COUNTER)->lockForUpdate()->first();

            if ($sequence === null) {
                try {
                    DB::table('order_number_sequences')->insert(['day' => self::COUNTER, 'last_value' => 1]);

                    return 1;
                } catch (UniqueConstraintViolationException) {
                    // Another order created the counter at the same instant: take the next value.
                    return $this->increment();
                }
            }

            return $this->increment($sequence->last_value);
        });

        return self::format($at ?? now(), $value);
    }

    public static function format(Carbon $at, int $rank): string
    {
        return sprintf('KM-%s-%04d', $at->format('ymd'), $rank);
    }

    private function increment(?int $current = null): int
    {
        $current ??= (int) DB::table('order_number_sequences')->where('day', self::COUNTER)->lockForUpdate()->value('last_value');
        DB::table('order_number_sequences')->where('day', self::COUNTER)->update(['last_value' => $current + 1]);

        return $current + 1;
    }
}
