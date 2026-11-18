<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Filament\Widgets\SiteAudience as SiteAudienceWidget;
use App\Models\User;
use App\Services\Storefront\SiteAudience;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Audience du site": storefront pages seen by people, one visitor a day, without robots, background calls or the team.
 */
class SiteAudienceTest extends TestCase
{
    use RefreshDatabase;

    private const BROWSER = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo(now()->setDate(2026, 11, 6)->setTime(15, 0));
    }

    public function test_a_visitor_counts_once_a_day_whatever_the_pages_seen(): void
    {
        $this->withHeader('User-Agent', self::BROWSER)->get('/')->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->get('/')->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get('/')->assertOk();

        $this->assertSame(2, DB::table('site_visits')->count());
        $this->assertSame(3, (int) DB::table('site_visits')->sum('pages'));
        $this->assertSame(['online' => 2, 'today' => 2, 'week' => 2, 'month' => 2, 'year' => 2], app(SiteAudience::class)->figures());
    }

    public function test_robots_background_calls_and_the_team_are_not_counted(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/')->assertOk();
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Purpose' => 'prefetch'])->get('/')->assertOk();
        $this->withHeaders(['User-Agent' => self::BROWSER, 'Accept' => 'application/json'])->get('/');
        $this->actingAs(User::factory()->staff(Role::Picker)->create())->withHeader('User-Agent', self::BROWSER)->get('/')->assertOk();

        $this->assertSame(0, DB::table('site_visits')->count());
    }

    public function test_the_chart_counts_new_visitors_by_hour_day_and_month(): void
    {
        $this->visit(now()->setTime(9, 10));
        $this->visit(now()->setTime(9, 40));
        $this->visit(now()->setTime(14, 5));
        $this->visit(now()->subDays(2)->setTime(11, 0));
        $this->visit(now()->subMonths(3));

        $audience = app(SiteAudience::class);

        $hours = $audience->series('today');
        $this->assertCount(24, $hours);
        $this->assertSame(['label' => '09h', 'value' => 2, 'current' => false], $hours[9]);
        $this->assertSame(1, $hours[14]['value']);
        $this->assertTrue($hours[15]['current']);

        $week = $audience->series('week');
        $this->assertCount(7, $week);
        $this->assertSame([3, 1], [$week[6]['value'], $week[4]['value']]);
        $this->assertSame(30, count($audience->series('month')));
        $this->assertSame([5, 4], [array_sum(array_column($audience->series('year'), 'value')), $audience->series('year')[10]['value']]);
    }

    public function test_visits_older_than_the_kept_period_are_deleted(): void
    {
        $this->visit(now()->subDays(SiteAudience::KEEP_DAYS + 1));
        $this->visit(now()->subDays(3));

        $this->assertSame(1, app(SiteAudience::class)->prune());
        $this->assertSame(1, DB::table('site_visits')->count());
    }

    public function test_the_manager_sees_the_audience_and_a_picker_does_not(): void
    {
        $this->visit(now()->subMinute());
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        Livewire::test(SiteAudienceWidget::class)
            ->assertSeeText('Audience du site')
            ->assertSeeText('En ligne maintenant')
            ->assertSeeText('Nouveaux visiteurs par heure')
            ->call('$set', 'period', 'year')
            ->assertSeeText('Visiteurs par mois · 2026')
            ->call('$set', 'period', 'nimporte')
            ->assertSet('period', 'today');

        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        $this->assertFalse(SiteAudienceWidget::canView());
    }

    private function visit(\DateTimeInterface $at): void
    {
        DB::table('site_visits')->insert([
            'visitor' => bin2hex(random_bytes(32)),
            'day' => $at->format('Y-m-d'),
            'first_seen_at' => $at,
            'last_seen_at' => $at,
            'pages' => 1,
        ]);
    }
}
