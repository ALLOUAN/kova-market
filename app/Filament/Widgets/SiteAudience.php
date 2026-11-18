<?php

namespace App\Filament\Widgets;

use App\Enums\Permission;
use App\Services\Storefront\SiteAudience as Audience;
use Filament\Widgets\Widget;

/**
 * "Audience du site" on the back-office home: people on the shop right now, visitors of the day, the week, the month
 * and the year, and a bar chart by hour, day or month. Counted without cookies (App\Services\Storefront\SiteAudience),
 * refreshed every 30 seconds.
 */
class SiteAudience extends Widget
{
    /** @var array<string, string> */
    public const PERIODS = ['today' => 'Aujourd’hui', 'week' => 'Semaine', 'month' => 'Mois', 'year' => 'Année'];

    protected static ?int $sort = -5;

    protected static bool $isLazy = false;

    protected string $view = 'filament.dashboard.audience';

    protected int|string|array $columnSpan = 'full';

    public string $period = 'today';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can(Permission::ManageOrders->value);
    }

    public function updatedPeriod(): void
    {
        if (! array_key_exists($this->period, self::PERIODS)) {
            $this->period = 'today';
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $audience = app(Audience::class);
        $bars = $audience->series($this->period);
        $values = array_column($bars, 'value');

        return [
            'figures' => $audience->figures(),
            'bars' => $bars,
            'max' => max(1, ...$values),
            'total' => array_sum($values),
            'chartTitle' => match ($this->period) {
                'week' => 'Visiteurs par jour · 7 derniers jours',
                'month' => 'Visiteurs par jour · '.now()->translatedFormat('F Y'),
                'year' => 'Visiteurs par mois · '.now()->year,
                default => 'Nouveaux visiteurs par heure',
            },
            'periods' => self::PERIODS,
        ];
    }
}
