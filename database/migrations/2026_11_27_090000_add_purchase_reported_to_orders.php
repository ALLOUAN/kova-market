<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the order's "Purchase" went to Meta, once per order whatever happens next (reload, return from CinetPay,
     * another device, change of status): from the server (Conversions API) and from the customer's browser (pixel).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('purchase_reported_at')->nullable()->after('review_invited_at');
            $table->dateTime('purchase_shown_at')->nullable()->after('purchase_reported_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['purchase_reported_at', 'purchase_shown_at']);
        });
    }
};
