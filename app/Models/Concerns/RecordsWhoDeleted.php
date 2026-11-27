<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For a model kept when deleted (soft deletes): who of the team deleted it, shown in the back-office "Corbeille";
 * forgotten when it is restored.
 *
 * @mixin Model
 */
trait RecordsWhoDeleted
{
    public static function bootRecordsWhoDeleted(): void
    {
        static::softDeleted(function (Model $model): void {
            $model->newQueryWithoutScopes()->whereKey($model->getKey())->toBase()->update(['deleted_by' => auth()->id()]);
            $model->forceFill(['deleted_by' => auth()->id()])->syncOriginalAttribute('deleted_by');
        });

        static::restored(function (Model $model): void {
            $model->newQueryWithoutScopes()->whereKey($model->getKey())->toBase()->update(['deleted_by' => null]);
            $model->forceFill(['deleted_by' => null])->syncOriginalAttribute('deleted_by');
        });
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by')->withTrashed();
    }
}
