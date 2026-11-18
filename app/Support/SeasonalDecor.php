<?php

namespace App\Support;

use App\Models\Setting;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Event decorations of the storefront (config/decorations.php, back-office "Décorations"): which one dresses the site
 * now. Each event is shown during its period in "auto", always in "on", never in "off"; its logo accessory and its
 * side decorations can each be switched off. One decoration at a time: an event forced "on" first, else the first
 * event of the list whose period holds today. The team previews any of them with ?decor=<event>.
 */
class SeasonalDecor
{
    public const AUTO = 'auto';

    public const ON = 'on';

    public const OFF = 'off';

    public const SETTING = 'decor.events';

    /** @var array<string, string> */
    public const MODES = [
        self::AUTO => 'Automatique, pendant sa période',
        self::ON => 'Toujours affichée',
        self::OFF => 'Jamais affichée',
    ];

    /**
     * Every event with its settings and its period around this date.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function events(?Carbon $at = null): array
    {
        $at ??= now();
        $saved = self::settings();

        return collect(config('decorations.events'))
            ->map(function (array $event, string $key) use ($saved, $at): array {
                $settings = [
                    'mode' => self::AUTO, 'starts_on' => null, 'ends_on' => null, 'logo' => true, 'sides' => true,
                    ...($saved[$key] ?? []),
                ];

                return [...$event, ...$settings, 'key' => $key, 'dates' => self::period($event, $settings, $at)];
            })
            ->all();
    }

    /**
     * The decoration shown now, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function current(?Carbon $at = null): ?array
    {
        $events = self::events($at);
        $at ??= now();

        if (($preview = self::preview()) && isset($events[$preview])) {
            return [...$events[$preview], 'logo' => true, 'sides' => true];
        }

        return collect($events)->first(fn (array $event) => $event['mode'] === self::ON)
            ?? collect($events)->first(fn (array $event) => $event['mode'] === self::AUTO
                && $event['dates'] !== null
                && $at->between($event['dates'][0]->copy()->startOfDay(), $event['dates'][1]->copy()->endOfDay()));
    }

    /**
     * The accessory worn by the logo now ("santa-hat", "heart"…), or null.
     */
    public static function logoAccessory(): ?string
    {
        $event = self::currentForRequest();

        return $event && $event['logo'] ? $event['accessory'] : null;
    }

    /**
     * The decoration of the page margins now, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function sides(): ?array
    {
        $event = self::currentForRequest();

        return $event && $event['sides'] ? $event : null;
    }

    /**
     * The decoration of this page, worked out once for the logo and the sides.
     *
     * @return array<string, mixed>|null
     */
    private static function currentForRequest(): ?array
    {
        $attributes = request()->attributes;

        if (! $attributes->has('kxd.current')) {
            $attributes->set('kxd.current', self::current());
        }

        return $attributes->get('kxd.current');
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function settings(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, '[]'), true);

        return is_array($saved) ? $saved : [];
    }

    /**
     * The event's period around a date: the dates typed in the back-office, else its yearly or computed period.
     *
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $settings
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function period(array $event, array $settings, Carbon $at): ?array
    {
        if (filled($settings['starts_on'] ?? null) && filled($settings['ends_on'] ?? null)) {
            return [Carbon::parse($settings['starts_on']), Carbon::parse($settings['ends_on'])];
        }

        $year = $at->year;

        return match (true) {
            is_array($event['period']) => self::yearly($event['period'][0], $event['period'][1], $at),
            $event['period'] === 'easter' => [($easter = self::easterSunday($year))->copy()->subDays(7), $easter->copy()->addDay()],
            $event['period'] === 'mothers_day' => [($day = self::mothersDay($year))->copy()->subDays(9), $day],
            $event['period'] === 'black_friday' => [($friday = Carbon::create($year, 11, 1)->nthOfMonth(4, Carbon::FRIDAY))->copy()->subDays(7), $friday->copy()->addDays(3)],
            default => null,
        };
    }

    /**
     * A "MM-DD" to "MM-DD" period around a date, across the new year when the end comes first (Christmas → January).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private static function yearly(string $from, string $to, Carbon $at): array
    {
        $start = Carbon::parse($at->year.'-'.$from);
        $end = Carbon::parse($at->year.'-'.$to);

        if ($end->lt($start)) {
            // In January, the period began last year; otherwise it ends next year.
            $at->format('m-d') <= $to ? $start->subYear() : $end->addYear();
        }

        return [$start, $end];
    }

    /**
     * Mother's Day in Côte d'Ivoire: the last Sunday of May.
     */
    public static function mothersDay(int $year): Carbon
    {
        $last = Carbon::create($year, 5, 31)->startOfDay();

        return $last->isSunday() ? $last : $last->previous(Carbon::SUNDAY);
    }

    /**
     * Easter Sunday (Gregorian computus, Meeus/Jones/Butcher).
     */
    public static function easterSunday(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    /**
     * ?decor=<event>: the team sees that decoration on the storefront before switching it on.
     */
    private static function preview(): ?string
    {
        $key = request()->query('decor');

        if (! is_string($key) || $key === '') {
            return null;
        }

        try {
            $user = request()->user();

            return $user && method_exists($user, 'canAccessPanel') && $user->canAccessPanel(Filament::getPanel('admin')) ? $key : null;
        } catch (Throwable) {
            return null;
        }
    }
}
