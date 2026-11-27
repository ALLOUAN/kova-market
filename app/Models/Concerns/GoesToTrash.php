<?php

namespace App\Models\Concerns;

use App\Support\TrashRetention;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Deleted from the back-office, the record goes to the "Corbeille" (App\Filament\Pages\Trash) for TrashRetention::DAYS days:
 * restorable there, or deleted for good (by hand, or by the daily `model:prune`).
 *
 * The columns unique in the database (slug, code, e-mail: trashUniqueColumns()) are set aside while in the bin,
 * so that a new record can take the same value; they come back with the record when nobody took them meanwhile.
 *
 * @mixin Model
 */
trait GoesToTrash
{
    use Prunable;
    use RecordsWhoDeleted;
    use SoftDeletes;

    /**
     * The values a restore could not give back (taken meanwhile): column => wanted value.
     *
     * @var array<string, string>
     */
    public array $trashConflicts = [];

    /**
     * Unique columns and their maximum length.
     *
     * @return array<string, int>
     */
    protected static function trashUniqueColumns(): array
    {
        return [];
    }

    public static function bootGoesToTrash(): void
    {
        static::softDeleted(function (Model $model): void {
            $kept = [];
            $changes = [];

            foreach (static::trashUniqueColumns() as $column => $max) {
                $value = $model->getAttribute($column);

                if (blank($value)) {
                    continue;
                }

                $suffix = '~'.$model->getKey();
                $kept[$column] = $value;
                $changes[$column] = mb_substr((string) $value, 0, $max - strlen($suffix)).$suffix;
            }

            if ($kept === []) {
                return;
            }

            $model->newQueryWithoutScopes()->whereKey($model->getKey())->toBase()
                ->update([...$changes, 'trashed_values' => json_encode($kept, JSON_UNESCAPED_UNICODE)]);
            $model->forceFill([...$changes, 'trashed_values' => $kept])->syncOriginal();
        });

        static::restored(function (Model $model): void {
            $kept = $model->trashed_values ?? [];
            $changes = [];

            foreach ($kept as $column => $value) {
                $taken = $model->newQueryWithoutScopes()->where($column, $value)->whereKeyNot($model->getKey())->exists();

                if ($taken) {
                    $model->trashConflicts[$column] = $value;
                } else {
                    $changes[$column] = $value;
                }
            }

            $model->newQueryWithoutScopes()->whereKey($model->getKey())->toBase()->update([...$changes, 'trashed_values' => null]);
            $model->forceFill([...$changes, 'trashed_values' => null])->syncOriginal();
        });
    }

    public function initializeGoesToTrash(): void
    {
        $this->mergeCasts(['trashed_values' => 'array']);
    }

    /**
     * Gone for good after TrashRetention::DAYS days in the bin (`php artisan model:prune`, daily).
     */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subDays(TrashRetention::DAYS));
    }

    /**
     * A value as the team knew it: the one set aside while in the bin, otherwise the current one.
     */
    public function valueBeforeTrash(string $column): mixed
    {
        return $this->trashed_values[$column] ?? $this->getAttribute($column);
    }
}
