<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Abandoned carts (back-office "Paniers abandonnés"): the contact typed on the order form before leaving it,
     * when the checkout was reached, and the WhatsApp reminders sent.
     */
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->string('contact_name')->nullable()->after('coupon_id');
            $table->string('contact_phone', 20)->nullable()->after('contact_name');
            $table->string('contact_email')->nullable()->after('contact_phone');
            $table->dateTime('checkout_started_at')->nullable()->after('contact_email');
            $table->dateTime('reminded_at')->nullable()->after('checkout_started_at');
            $table->unsignedTinyInteger('reminders_count')->default(0)->after('reminded_at');

            $table->index('updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            $table->dropIndex(['updated_at']);
            $table->dropColumn(['contact_name', 'contact_phone', 'contact_email', 'checkout_started_at', 'reminded_at', 'reminders_count']);
        });
    }
};
