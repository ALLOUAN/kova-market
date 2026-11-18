<?php

namespace App\Services\Storefront;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Audience of the storefront without cookies (dashboard "Audience du site"). A page seen by a person records one row
 * per visitor and per day: the visitor is a keyed hash of the address, the browser and the day, so it changes every
 * day and nothing personal is kept. Robots, the back-office and its team are not counted.
 */
class SiteAudience
{
    /** A visitor seen within these minutes is "en ligne maintenant". */
    public const ONLINE_MINUTES = 5;

    /** Rows older than this are deleted (audience:prune, daily). */
    public const KEEP_DAYS = 400;

    /** Search engines, link previews and monitoring are not people. */
    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview|headless|lighthouse|curl|wget|python|monitor|uptime|scan/i';

    public function record(Request $request): void
    {
        $agent = (string) $request->userAgent();

        if ($agent === '' || preg_match(self::BOTS, $agent)) {
            return;
        }

        $now = now();
        $day = $now->toDateString();
        $visitor = hash_hmac('sha256', $request->ip().'|'.$agent.'|'.$day, (string) config('app.key'));

        DB::table('site_visits')->upsert(
            [['visitor' => $visitor, 'day' => $day, 'first_seen_at' => $now, 'last_seen_at' => $now, 'pages' => 1]],
            ['visitor', 'day'],
            ['last_seen_at' => $now, 'pages' => DB::raw('pages + 1')],
        );
    }

    /**
     * @return array{online: int, today: int, week: int, month: int, year: int}
     */
    public function figures(): array
    {
        $since = fn (Carbon $from) => DB::table('site_visits')->where('day', '>=', $from->toDateString())->count();

        return [
            'online' => DB::table('site_visits')->where('last_seen_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))->count(),
            'today' => $since(today()),
            'week' => $since(today()->subDays(6)),
            'month' => $since(today()->startOfMonth()),
            'year' => $since(today()->startOfYear()),
        ];
    }

    /**
     * The bars of the chart: new visitors by hour today, visitors by day over the week or the month, by month over
     * the year.
     *
     * @return list<array{label: string, value: int, current: bool}>
     */
    public function series(string $period): array
    {
        return match ($period) {
            'week' => $this->days(today()->subDays(6), today(), fn (Carbon $day) => ucfirst($day->translatedFormat('D j'))),
            'month' => $this->days(today()->startOfMonth(), today()->endOfMonth()->startOfDay(), fn (Carbon $day) => (string) $day->day),
            'year' => $this->months(),
            default => $this->hours(),
        };
    }

    /**
     * @return list<array{label: string, value: int, current: bool}>
     */
    private function hours(): array
    {
        $counts = DB::table('site_visits')->where('day', today()->toDateString())->pluck('first_seen_at')
            ->countBy(fn ($seen) => Carbon::parse($seen)->hour);

        return array_map(fn (int $hour) => [
            'label' => sprintf('%02dh', $hour),
            'value' => (int) ($counts[$hour] ?? 0),
            'current' => $hour === now()->hour,
        ], range(0, 23));
    }

    /**
     * @param  callable(Carbon): string  $label
     * @return list<array{label: string, value: int, current: bool}>
     */
    private function days(Carbon $from, Carbon $to, callable $label): array
    {
        $counts = $this->perDay($from, $to);
        $bars = [];

        for ($day = $from->copy(); $day->lte($to); $day->addDay()) {
            $bars[] = ['label' => $label($day), 'value' => (int) ($counts[$day->toDateString()] ?? 0), 'current' => $day->isToday()];
        }

        return $bars;
    }

    /**
     * @return list<array{label: string, value: int, current: bool}>
     */
    private function months(): array
    {
        $counts = collect($this->perDay(today()->startOfYear(), today()))
            ->groupBy(fn (int $count, string $day) => (int) substr($day, 5, 2), preserveKeys: true)
            ->map->sum();

        return array_map(fn (int $month) => [
            'label' => ucfirst(Carbon::create(null, $month, 1)->translatedFormat('M')),
            'value' => (int) ($counts[$month] ?? 0),
            'current' => $month === now()->month,
        ], range(1, 12));
    }

    /**
     * Visitors of each day between two dates, by "Y-m-d".
     *
     * @return array<string, int>
     */
    private function perDay(Carbon $from, Carbon $to): array
    {
        return DB::table('site_visits')
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->select('day', DB::raw('count(*) as visitors'))
            ->groupBy('day')
            ->pluck('visitors', 'day')
            ->mapWithKeys(fn ($count, $day) => [substr((string) $day, 0, 10) => (int) $count])
            ->all();
    }

    public function prune(): int
    {
        return DB::table('site_visits')->where('day', '<', today()->subDays(self::KEEP_DAYS)->toDateString())->delete();
    }
}
