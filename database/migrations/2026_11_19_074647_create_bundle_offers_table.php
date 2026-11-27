<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bundles (back-office "Offres et bundles › Bundles", as in EasySell): several products offered together at a
     * reduced price on the page of each of them. Bought, they go to the cart as one group of lines (same
     * "bundle_group"), discounted while the group is whole.
     */
    public function up(): void
    {
        Schema::create('bundle_offers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->string('discount_type', 10)->default('percent');
            $table->unsignedInteger('discount_value')->default(0);
            $table->string('title')->default('Le bundle complet');
            $table->string('subtitle')->nullable();
            $table->string('tag')->nullable();
            $table->string('standard_label')->default('Prix normal');
            $table->boolean('hide_compare_price')->default(false);
            $table->boolean('selected_by_default')->default(true);
            $table->boolean('split_discount')->default(true);
            $table->boolean('disable_variants')->default(false);
            $table->string('layout', 10)->default('cards');
            $table->string('color', 20)->default('orange');
            $table->unsignedTinyInteger('radius')->default(14);
            $table->json('placements');
            $table->timestamps();
        });

        Schema::create('bundle_offer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedSmallInteger('position')->default(0);
        });

        // Times a bundle was shown, per day (statistics of the list).
        Schema::create('bundle_offer_views', function (Blueprint $table) {
            $table->foreignId('bundle_offer_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('views')->default(0);

            $table->primary(['bundle_offer_id', 'day']);
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->foreignId('bundle_offer_id')->nullable()->after('product_variant_id')->constrained()->nullOnDelete();
            $table->uuid('bundle_group')->nullable()->after('bundle_offer_id');
            // The cart keeps its own index before the variant's unique one goes: a variant may now be in the cart
            // alone and in a bundle.
            $table->index('cart_id');
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropUnique(['cart_id', 'product_variant_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('bundle_offer_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bundle_offer_id');
        });

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bundle_offer_id');
            $table->dropColumn('bundle_group');
            $table->unique(['cart_id', 'product_variant_id']);
        });

        Schema::dropIfExists('bundle_offer_views');
        Schema::dropIfExists('bundle_offer_items');
        Schema::dropIfExists('bundle_offers');
    }
};
