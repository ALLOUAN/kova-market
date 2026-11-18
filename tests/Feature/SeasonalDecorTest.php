<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Pages\Decorations;
use App\Models\Setting;
use App\Models\User;
use App\Support\SeasonalDecor;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Event decorations (Contenus › Décorations): each big event of the year dresses the logo and the sides of the site
 * during its period, or always, or never; one at a time; previewed by the team before switching it on.
 */
class SeasonalDecorTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_event_comes_on_its_own_during_its_period(): void
    {
        $this->assertDecor('2026-12-10', 'christmas', 'kova-logo-accessory--santa-hat');
        $this->assertDecor('2027-01-03', 'new_year', 'kova-logo-accessory--party-hat');
        $this->assertDecor('2027-02-12', 'valentine', 'kova-logo-accessory--heart');
        $this->assertDecor('2027-03-25', 'easter', 'kova-logo-accessory--bunny-ears');
        $this->assertDecor('2027-05-27', 'mothers_day', 'kova-logo-accessory--flower');
        $this->assertDecor('2026-08-05', 'independence', 'kova-logo-accessory--flag');
        $this->assertDecor('2026-09-15', 'back_to_school', 'kova-logo-accessory--grad-cap');
        $this->assertDecor('2026-11-25', 'black_friday', 'kova-logo-accessory--price-tag');

        // Nothing between the events, and no Ramadan nor Tabaski without their dates of the year.
        $this->travelTo(Carbon::parse('2026-06-20'));
        $this->get(route('home'))->assertOk()->assertDontSee('class="kxd', false)->assertDontSee('kova-logo-accessory', false);
    }

    public function test_the_computed_dates_follow_the_calendar(): void
    {
        $this->assertSame(['2026-04-05', '2027-03-28'], [SeasonalDecor::easterSunday(2026)->toDateString(), SeasonalDecor::easterSunday(2027)->toDateString()]);
        $this->assertSame(['2026-05-31', '2027-05-30'], [SeasonalDecor::mothersDay(2026)->toDateString(), SeasonalDecor::mothersDay(2027)->toDateString()]);

        $friday = SeasonalDecor::period(config('decorations.events.black_friday'), [], Carbon::parse('2026-11-01'));
        $this->assertSame(['2026-11-20', '2026-11-30'], [$friday[0]->toDateString(), $friday[1]->toDateString()]);

        // New year across the turn of the year.
        $newYear = SeasonalDecor::period(config('decorations.events.new_year'), [], Carbon::parse('2027-01-05'));
        $this->assertSame(['2026-12-31', '2027-01-10'], [$newYear[0]->toDateString(), $newYear[1]->toDateString()]);
    }

    public function test_modes_dates_and_parts_are_set_per_event(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10'));
        Setting::store([SeasonalDecor::SETTING => json_encode([
            'christmas' => ['mode' => SeasonalDecor::OFF],
            'tabaski' => ['mode' => SeasonalDecor::AUTO, 'starts_on' => '2026-12-08', 'ends_on' => '2026-12-12', 'logo' => false, 'sides' => true],
        ])]);

        // Christmas off: the Tabaski of the dates typed shows, its illustration on the sides but nothing on the logo.
        $this->get(route('home'))->assertOk()
            ->assertSee('kxd--tabaski', false)
            ->assertSee('assets/images/decor/tabaski-scene-left-base.webp', false)
            ->assertSee('assets/images/decor/tabaski-scene-right-lantern-left.webp', false)
            ->assertSee('kxd__part--swing', false)
            ->assertDontSee('kova-logo-accessory', false);

        Setting::store([SeasonalDecor::SETTING => json_encode(['valentine' => ['mode' => SeasonalDecor::ON]])]);
        $this->get(route('home'))->assertSee('kxd--valentine', false);
    }

    public function test_the_team_previews_a_decoration_and_visitors_never_see_a_preview(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo(Carbon::parse('2026-06-20'));

        $this->get(route('home', ['decor' => 'ramadan']))->assertOk()->assertDontSee('kxd--ramadan', false);

        $this->actingAs(User::factory()->staff(Role::Manager)->create())
            ->get(route('home', ['decor' => 'ramadan']))
            ->assertOk()
            ->assertSee('kxd--ramadan', false)
            ->assertSee('kova-logo-accessory--crescent', false);
    }

    public function test_the_back_office_sets_each_event(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->staff(Role::SuperAdmin)->create());
        $this->travelTo(Carbon::parse('2026-06-20'));

        $this->get(Decorations::getUrl())->assertOk()->assertSeeText('Saint-Valentin')->assertSeeText('Tabaski')->assertSeeText('Aperçu');

        // The end of a period cannot come before its start.
        Livewire::test(Decorations::class)
            ->fillForm(['events.ramadan.starts_on' => '2027-03-10', 'events.ramadan.ends_on' => '2027-02-08'])
            ->call('save')
            ->assertHasFormErrors(['events.ramadan.ends_on']);

        // Only one decoration forced on.
        Livewire::test(Decorations::class)
            ->fillForm(['events.ramadan.starts_on' => '2027-02-08', 'events.ramadan.ends_on' => '2027-03-10', 'events.valentine.mode' => SeasonalDecor::ON, 'events.easter.mode' => SeasonalDecor::ON])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Une seule décoration peut être « Toujours affichée »');
        $this->assertNull(Setting::get(SeasonalDecor::SETTING));

        Livewire::test(Decorations::class)
            ->fillForm(['events.ramadan.starts_on' => '2027-02-08', 'events.ramadan.ends_on' => '2027-03-10', 'events.independence.mode' => SeasonalDecor::ON, 'events.independence.logo' => false])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Décorations enregistrées');

        $saved = SeasonalDecor::settings();
        $this->assertSame(['2027-02-08', '2027-03-10'], [$saved['ramadan']['starts_on'], $saved['ramadan']['ends_on']]);
        $this->assertSame([SeasonalDecor::ON, false], [$saved['independence']['mode'], $saved['independence']['logo']]);
        $this->assertSame('Fête de l’Indépendance', Decorations::getNavigationBadge());
        $this->get(route('home'))->assertSee('kxd--independence', false)->assertDontSee('kova-logo-accessory', false);
    }

    private function assertDecor(string $date, string $event, string $accessory): void
    {
        $this->travelTo(Carbon::parse($date));

        $this->get(route('home'))->assertOk()
            ->assertSee("kxd--{$event}", false)
            ->assertSee($accessory, false);
    }
}
