<?php

namespace App\Models;

use App\Models\Concerns\GoesToTrash;
use App\Models\Concerns\RedirectsOldSlugs;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Route;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['name', 'slug', 'logo', 'promo_label', 'is_visible', 'position', 'meta_title', 'meta_description'])]
class Brand extends Model
{
    use GoesToTrash;

    /**
     * Set aside while in the back-office "Corbeille", so that a new record can take it.
     *
     * @return array<string, int>
     */
    protected static function trashUniqueColumns(): array
    {
        return ['slug' => 255];
    }

    /** @use HasFactory<BrandFactory> */
    use HasFactory, LogsActivity, RedirectsOldSlugs;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Public listing of the brand ("#" until the brand page route is registered).
     */
    public function url(): string
    {
        return Route::has('brands.show') ? route('brands.show', $this) : '#';
    }

    #[Scope]
    protected function ordered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * Shown on the site (not taken off with "Masquer du site").
     */
    #[Scope]
    protected function visible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
        ];
    }
}
