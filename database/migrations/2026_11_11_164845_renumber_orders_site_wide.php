<?php

use App\Services\Checkout\OrderNumberGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Order numbers follow the rank of the order on the whole site, no longer within its day: every existing order
     * (trashed ones included) is renumbered in the order it was placed, and the site-wide counter starts after them.
     */
    public function up(): void
    {
        $orders = DB::table('orders')->orderBy('created_at')->orderBy('id')->get(['id', 'created_at']);

        DB::transaction(function () use ($orders): void {
            // Two passes, so that a new number never collides with an old one still in place.
            foreach ($orders as $order) {
                DB::table('orders')->where('id', $order->id)->update(['number' => 'TMP-'.$order->id]);
            }

            foreach ($orders->values() as $rank => $order) {
                DB::table('orders')->where('id', $order->id)->update([
                    'number' => OrderNumberGenerator::format(Carbon::parse($order->created_at), $rank + 1),
                ]);
            }

            DB::table('order_number_sequences')->delete();
            DB::table('order_number_sequences')->insert(['day' => OrderNumberGenerator::COUNTER, 'last_value' => $orders->count()]);
        });
    }

    /**
     * The former daily numbers are not restored: the site-wide numbers stay.
     */
    public function down(): void
    {
        //
    }
};
