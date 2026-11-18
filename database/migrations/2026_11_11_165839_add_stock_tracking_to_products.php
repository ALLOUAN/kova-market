<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stock tracking can be switched off per product ("Stock non suivi"): the product stays on sale whatever its
     * stock. The counted stock of each variant is kept aside meanwhile, and given back when tracking resumes.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('track_stock')->default(true)->after('stock');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedInteger('stock_before_untracked')->nullable()->after('stock');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('track_stock'));
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('stock_before_untracked'));
    }
};
