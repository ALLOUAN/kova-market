<?php

namespace App\Filament\Support;

use App\Models\Category;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Selection boxes of the categories and brands lists: show on the site, hide from the site, delete in one go.
 * A category is shown or hidden with its sub-categories (App\Models\Category::setVisibility()).
 */
class VisibilityActions
{
    public static function column(): ToggleColumn
    {
        return ToggleColumn::make('is_visible')
            ->label('Sur le site')
            ->alignCenter()
            ->updateStateUsing(function (Model $record, bool $state): bool {
                self::apply($record, $state);

                return $state;
            });
    }

    public static function filter(): TernaryFilter
    {
        return TernaryFilter::make('is_visible')
            ->label('Sur le site')
            ->placeholder('Toutes')
            ->trueLabel('Visibles')
            ->falseLabel('Masquées');
    }

    /**
     * @param  Closure(Model): ?string  $whyNotDeletable  reason a record must stay, null when it can go
     */
    public static function group(string $noun, Closure $whyNotDeletable, ?Closure $canDelete = null): BulkActionGroup
    {
        return BulkActionGroup::make([
            self::visibility(true, $noun),
            self::visibility(false, $noun),
            BulkAction::make('deleteSelected')
                ->label('Supprimer la sélection')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible($canDelete ?? true)
                ->requiresConfirmation()
                ->modalHeading("Supprimer les {$noun} sélectionnées ?")
                ->modalSubmitActionLabel('Supprimer')
                ->action(function (Collection $records) use ($whyNotDeletable, $noun): void {
                    $kept = [];

                    foreach ($records as $record) {
                        if ($reason = $whyNotDeletable($record)) {
                            $kept[] = "{$record->name} ({$reason})";

                            continue;
                        }

                        $record->delete();
                    }

                    $deleted = $records->count() - count($kept);
                    $notification = Notification::make()->title("{$deleted} {$noun} supprimée(s)");
                    $kept === []
                        ? $notification->success()
                        : $notification->warning()->body('Laissée(s) en place : '.implode(' ; ', array_slice($kept, 0, 5)).(count($kept) > 5 ? '…' : ''));
                    $notification->send();
                })
                ->deselectRecordsAfterCompletion(),
        ])->label('Actions sur la sélection')->button();
    }

    private static function visibility(bool $visible, string $noun): BulkAction
    {
        return BulkAction::make($visible ? 'showSelected' : 'hideSelected')
            ->label($visible ? 'Rendre visible sur le site' : 'Masquer du site')
            ->icon($visible ? 'heroicon-o-eye' : 'heroicon-o-eye-slash')
            ->color($visible ? 'success' : 'gray')
            ->action(function (Collection $records) use ($visible, $noun): void {
                $records->each(fn (Model $record) => self::apply($record, $visible));

                Notification::make()
                    ->title($records->count()." {$noun} ".($visible ? 'visible(s) sur le site' : 'masquée(s) du site'))
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function apply(Model $record, bool $visible): void
    {
        $record instanceof Category
            ? $record->setVisibility($visible)
            : $record->forceFill(['is_visible' => $visible])->save();
    }
}
