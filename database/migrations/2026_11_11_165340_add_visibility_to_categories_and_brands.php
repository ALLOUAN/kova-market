<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Categories and brands can be taken off the site without being deleted (back-office "Masquer du site").
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('is_visible')->default(true)->after('is_featured');
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->boolean('is_visible')->default(true)->after('promo_label');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('is_visible'));
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('is_visible'));
    }
};
