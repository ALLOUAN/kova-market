<?php

namespace App\Filament\Pages;

use App\Filament\Support\TrashTypes;
use App\Models\Category;
use App\Support\TrashRetention;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "Corbeille" (Administration): what the team deleted in the back-office, type by type (App\Filament\Support\TrashTypes).
 * An element is restored as it was, or deleted for good; left alone, it goes for good after
 * TrashRetention::DAYS days (`model:prune`, daily). Each member sees the types they may delete.
 */
class Trash extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Corbeille';

    protected static ?string $title = 'Corbeille';

    protected static ?string $slug = 'corbeille';

    protected string $view = 'filament.pages.trash';

    #[Url(as: 'type')]
    public string $type = '';

    public static function canAccess(): bool
    {
        return TrashTypes::available() !== [];
    }

    public function mount(): void
    {
        $available = TrashTypes::available();
        abort_if($available === [], 403);

        if (! array_key_exists($this->type, $available)) {
            // The first type holding something, or the first type.
            $this->type = collect(array_keys($available))->first(fn (string $key) => TrashTypes::count($key) > 0) ?? array_key_first($available);
        }
    }

    public function showType(string $key): void
    {
        abort_unless(array_key_exists($key, TrashTypes::available()), 403);

        $this->type = $key;
        $this->resetTable();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'types' => collect(TrashTypes::available())->map(fn (array $type, string $key) => ['label' => $type['label'], 'count' => TrashTypes::count($key)]),
            'days' => TrashRetention::DAYS,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => TrashTypes::query($this->currentType()))
            ->defaultSort('deleted_at', 'desc')
            ->columns([
                TextColumn::make('trash_name')
                    ->label('Élément')
                    ->state(fn (Model $record) => ($this->typeConfig()['name'])($record))
                    ->description(fn (Model $record) => isset($this->typeConfig()['detail']) ? ($this->typeConfig()['detail'])($record) : null)
                    ->weight('bold')
                    ->wrap(),
                TextColumn::make('deleted_at')
                    ->label('Supprimé le')
                    ->dateTime('d/m/Y à H:i')
                    ->description(fn (Model $record) => $record->deleted_at?->diffForHumans())
                    ->sortable(),
                TextColumn::make('deletedBy.name')
                    ->label('Par')
                    ->placeholder('—'),
                TextColumn::make('purge')
                    ->label('Suppression définitive')
                    ->state(fn (Model $record) => $this->isFinal()
                        ? 'Le '.$record->deleted_at->copy()->addDays(TrashRetention::DAYS)->format('d/m/Y')
                        : 'Jamais : conservé')
                    ->badge()
                    ->color(fn () => $this->isFinal() ? 'warning' : 'gray'),
            ])
            ->recordActions([
                Action::make('restore')
                    ->label('Restaurer')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->action(fn (Model $record) => $this->restore(new Collection([$record]))),
                Action::make('forceDelete')
                    ->label('Supprimer définitivement')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn () => $this->isFinal())
                    ->requiresConfirmation()
                    ->modalHeading('Supprimer définitivement ?')
                    ->modalDescription('Cet élément ne pourra plus être restauré.')
                    ->modalSubmitActionLabel('Supprimer définitivement')
                    ->action(fn (Model $record) => $this->forceDelete(new Collection([$record]))),
            ])
            ->toolbarActions([
                BulkAction::make('restoreSelected')
                    ->label('Restaurer la sélection')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->action(fn (Collection $records) => $this->restore($records))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('forceDeleteSelected')
                    ->label('Supprimer définitivement')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn () => $this->isFinal())
                    ->requiresConfirmation()
                    ->modalHeading('Supprimer définitivement la sélection ?')
                    ->modalDescription('Ces éléments ne pourront plus être restaurés.')
                    ->modalSubmitActionLabel('Supprimer définitivement')
                    ->action(fn (Collection $records) => $this->forceDelete($records))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->headerActions([
                Action::make('empty')
                    ->label('Vider')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->outlined()
                    ->visible(fn () => $this->isFinal() && TrashTypes::count($this->currentType()) > 0)
                    ->requiresConfirmation()
                    ->modalHeading(fn () => 'Vider « '.$this->typeConfig()['label'].' » ?')
                    ->modalDescription('Tous les éléments de cette rubrique seront supprimés définitivement.')
                    ->modalSubmitActionLabel('Vider')
                    ->action(fn () => $this->forceDelete(TrashTypes::query($this->currentType())->get())),
            ])
            ->emptyStateIcon(Heroicon::OutlinedTrash)
            ->emptyStateHeading('Rien dans cette rubrique')
            ->emptyStateDescription('Les éléments supprimés arrivent ici.');
    }

    /**
     * @param  Collection<int, Model>  $records
     */
    private function restore(Collection $records): void
    {
        $notes = [];

        foreach ($records as $record) {
            // A sub-category comes back under its category: the category comes back too.
            if ($record instanceof Category && $record->parent_id && ($parent = Category::onlyTrashed()->find($record->parent_id))) {
                $parent->restore();
            }

            $record->restore();

            foreach ($record->trashConflicts ?? [] as $column => $value) {
                $notes[] = '« '.$value.' » est déjà pris : « '.$record->getAttribute($column).' » est gardé à la place, à modifier.';
            }
        }

        $notification = Notification::make()->title($records->count() > 1 ? $records->count().' éléments restaurés' : 'Élément restauré');
        $notes === [] ? $notification->success() : $notification->warning()->body(implode(' ', $notes))->persistent();
        $notification->send();
    }

    /**
     * @param  Collection<int, Model>  $records
     */
    private function forceDelete(Collection $records): void
    {
        abort_unless($this->isFinal(), 403);

        $kept = 0;

        foreach ($records as $record) {
            try {
                $record->forceDelete();
            } catch (QueryException) {
                // Still referred to elsewhere (an order, a usage): it stays in the bin.
                $kept++;
            }
        }

        $deleted = $records->count() - $kept;
        $notification = Notification::make()->title($deleted.' élément'.($deleted > 1 ? 's' : '').' supprimé'.($deleted > 1 ? 's' : '').' définitivement');
        $kept === 0
            ? $notification->success()
            : $notification->warning()->body($kept.' élément'.($kept > 1 ? 's sont encore utilisés' : ' est encore utilisé').' ailleurs : laissé'.($kept > 1 ? 's' : '').' dans la corbeille.');
        $notification->send();
    }

    private function currentType(): string
    {
        abort_unless(array_key_exists($this->type, TrashTypes::available()), 403);

        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    private function typeConfig(): array
    {
        return TrashTypes::all()[$this->currentType()];
    }

    private function isFinal(): bool
    {
        return $this->typeConfig()['final'];
    }
}
