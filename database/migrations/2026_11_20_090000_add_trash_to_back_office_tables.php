<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The back-office "Corbeille": what the team deletes is kept 30 days, restorable (App\Models\Concerns\GoesToTrash).
 * deleted_by: who deleted it; trashed_values: the unique values (slug, code, e-mail) set aside while in the bin, so a
 * new record may take them. Orders and team accounts were already kept: they only learn who deleted them.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = [
        'banners', 'brands', 'bundle_offers', 'categories', 'contact_messages', 'coupons', 'delivery_zones', 'faqs',
        'newsletter_campaigns', 'newsletter_subscribers', 'attributes', 'promotions', 'quantity_offers', 'testimonials',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->softDeletes()->index();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->json('trashed_values')->nullable();
            });
        }

        foreach (['orders', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ([...self::TABLES, 'orders', 'users'] as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropColumn('deleted_by');

                if ($name !== 'orders' && $name !== 'users') {
                    $table->dropIndex(['deleted_at']);
                    $table->dropSoftDeletes();
                    $table->dropColumn('trashed_values');
                }
            });
        }
    }
};
