<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quantity offers (back-office "Offres et bundles"): the more of a product the customer buys, the less each one
     * costs ("2 achetés : −10 % sur chacun"). An offer covers chosen products, or every product sold by the piece.
     */
    public function up(): void
    {
        Schema::create('quantity_offers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('applies_to_all')->default(false);
            // [{quantity, type: "percent"|"amount", value, badge}], from 2 articles up.
            $table->json('tiers');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('product_quantity_offer', function (Blueprint $table) {
            $table->foreignId('quantity_offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->primary(['quantity_offer_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_quantity_offer');
        Schema::dropIfExists('quantity_offers');
    }
};
