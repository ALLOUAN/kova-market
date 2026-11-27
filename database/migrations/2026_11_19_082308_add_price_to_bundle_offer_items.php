<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The price of a product in its bundle, typed in the back-office ("Prix par produit" bundles).
     */
    public function up(): void
    {
        Schema::table('bundle_offer_items', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable()->after('quantity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bundle_offer_items', fn (Blueprint $table) => $table->dropColumn('price'));
    }
};
