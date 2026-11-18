<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Storefront audience (dashboard "Audience du site"): one row per visitor and per day. The visitor is a keyed hash
     * of the address, the browser and the day: no cookie, nothing personal stored, and a new id every day.
     */
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            $table->char('visitor', 64);
            $table->date('day');
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->unsignedInteger('pages')->default(1);

            $table->unique(['visitor', 'day']);
            $table->index('day');
            $table->index('last_seen_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
