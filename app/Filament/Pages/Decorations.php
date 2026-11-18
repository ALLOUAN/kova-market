<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Setting;
use App\Support\SeasonalDecor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Contenus › Décorations: the decoration of each big event of the year (config/decorations.php, Noël, Saint-Valentin,
 * Tabaski…): shown automatically during its period, always, or never; its dates; on the logo and on the sides of the
 * site; previewed on the storefront before switching it on (App\Support\SeasonalDecor).
 */
class Decorations extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Contenus';

    protected static ?int $navigationSort = 6;

    protected static ?string $title = 'Décorations des événements';

    protected static ?string $navigationLabel = 'Décorations';

    protected static ?string $slug = 'decorations';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permission::ManageContent->value);
    }

    public static function getNavigationBadge(): ?string
    {
        return SeasonalDecor::current()['name'] ?? null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'success';
    }

    public function getSubheading(): string
    {
        $current = SeasonalDecor::current();

        return $current
            ? "En ce moment sur le site : « {$current['name']} ». Une seule décoration à la fois : une décoration « Toujours affichée » passe avant les autres."
            : 'Aucune décoration en ce moment. Chaque décoration habille les côtés du site et le logo pendant son événement, sans gêner la navigation.';
    }

    public function mount(): void
    {
        $this->form->fill(['events' => collect(SeasonalDecor::events())
            ->map(fn (array $event) => [
                'mode' => $event['mode'],
                'starts_on' => $event['starts_on'],
                'ends_on' => $event['ends_on'],
                'logo' => (bool) $event['logo'],
                'sides' => (bool) $event['sides'],
            ])
            ->all()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(['default' => 1, 'lg' => 2])
            ->components(collect(SeasonalDecor::events())->map(fn (array $event, string $key) => $this->eventSection($key, $event))->values()->all());
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function eventSection(string $key, array $event): Section
    {
        return Section::make($event['name'])
            ->description($event['summary'])
            ->icon(Heroicon::OutlinedSparkles)
            ->headerActions([
                Action::make("preview_{$key}")
                    ->label('Aperçu')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->size('sm')
                    ->url(route('home', ['decor' => $key]), shouldOpenInNewTab: true),
            ])
            ->columns(2)
            ->schema([
                Select::make("events.{$key}.mode")
                    ->label('Affichage')
                    ->options(SeasonalDecor::MODES)
                    ->selectablePlaceholder(false)
                    ->live()
                    ->columnSpanFull(),
                DatePicker::make("events.{$key}.starts_on")
                    ->label('Du')
                    ->native(false)
                    ->displayFormat('d/m/Y'),
                DatePicker::make("events.{$key}.ends_on")
                    ->label('Au')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->afterOrEqual("events.{$key}.starts_on"),
                Placeholder::make("events.{$key}.period_hint")
                    ->hiddenLabel()
                    ->content(fn () => $this->periodHint($event))
                    ->columnSpanFull(),
                Toggle::make("events.{$key}.logo")->label('Sur le logo')->onColor('success'),
                Toggle::make("events.{$key}.sides")->label('Sur les côtés du site')->onColor('success'),
            ]);
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function periodHint(array $event): string
    {
        if ($event['period'] === null) {
            return 'Ses dates changent chaque année (calendrier lunaire) : indiquez-les pour l’affichage automatique.';
        }

        $dates = SeasonalDecor::period($event, [], now());

        return 'Dates vides : du '.$dates[0]->translatedFormat('j F').' au '.$dates[1]->translatedFormat('j F').' cette année'
            .(is_string($event['period']) ? ' (calculé chaque année)' : ' (chaque année)').'.';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Enregistrer')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $events = $this->form->getState()['events'] ?? [];

        if (collect($events)->where('mode', SeasonalDecor::ON)->count() > 1) {
            Notification::make()->title('Une seule décoration peut être « Toujours affichée »')->body('Passez les autres en « Automatique » ou « Jamais affichée ».')->danger()->send();

            return;
        }

        Setting::store([SeasonalDecor::SETTING => json_encode(collect($events)->map(fn (array $event) => [
            'mode' => $event['mode'] ?? SeasonalDecor::AUTO,
            'starts_on' => filled($event['starts_on'] ?? null) ? Carbon::parse($event['starts_on'])->toDateString() : null,
            'ends_on' => filled($event['ends_on'] ?? null) ? Carbon::parse($event['ends_on'])->toDateString() : null,
            'logo' => (bool) ($event['logo'] ?? true),
            'sides' => (bool) ($event['sides'] ?? true),
        ])->all())]);

        Notification::make()
            ->title('Décorations enregistrées')
            ->body(($current = SeasonalDecor::current()) ? "En ce moment sur le site : « {$current['name']} »." : 'Aucune décoration en ce moment.')
            ->success()
            ->send();
    }
}
