<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Filament\Pages\Trash;
use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\User;
use App\Support\TrashRetention;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The back-office "Corbeille": what the team deletes is kept 30 days, restorable or deleted for good.
 */
class TrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->staff(Role::SuperAdmin)->create(['name' => 'Awa Admin']);
        $this->actingAs($this->admin);
    }

    public function test_a_deleted_element_goes_to_the_bin_with_who_deleted_it_and_comes_back_as_it_was(): void
    {
        $brand = Brand::factory()->create(['name' => 'Samsung', 'slug' => 'samsung']);

        Livewire::test(EditBrand::class, ['record' => $brand->getRouteKey()])->callAction(DeleteAction::class);

        $this->assertSoftDeleted($brand);
        $trashed = Brand::onlyTrashed()->sole();
        $this->assertSame($this->admin->id, $trashed->deleted_by);
        $this->assertSame('samsung', $trashed->valueBeforeTrash('slug'));

        // In the bin, under its type, with who deleted it and when it goes for good.
        Livewire::test(Trash::class, ['type' => 'brands'])
            ->assertCanSeeTableRecords([$trashed])
            ->assertSee('Samsung')
            ->assertSee('Awa Admin')
            ->assertSee('Le '.now()->addDays(TrashRetention::DAYS)->format('d/m/Y'))
            ->callAction(TestAction::make('restore')->table($trashed));

        $brand->refresh();
        $this->assertFalse($brand->trashed());
        $this->assertSame('samsung', $brand->slug);
        $this->assertNull($brand->deleted_by);
        $this->assertNull($brand->trashed_values);
    }

    public function test_a_unique_value_is_free_while_in_the_bin_and_a_restore_says_when_it_was_taken(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'NOEL2026']);
        $coupon->delete();

        // The code can be given to a new coupon; the one in the bin no longer answers to it.
        $new = Coupon::factory()->create(['code' => 'NOEL2026']);
        $this->assertTrue(Coupon::findByCode('NOEL2026')->is($new));

        Livewire::test(Trash::class, ['type' => 'coupons'])
            ->assertSee('NOEL2026')
            ->callAction(TestAction::make('restore')->table($coupon))
            ->assertNotified();

        $coupon->refresh();
        $this->assertFalse($coupon->trashed());
        $this->assertSame('NOEL2026~'.$coupon->id, $coupon->code);

        // A newsletter subscriber deleted by the team can sign up again from the site.
        $subscriber = NewsletterSubscriber::subscribe('awa@example.com', 'footer');
        $subscriber->delete();
        $this->assertNotSame($subscriber->getKey(), NewsletterSubscriber::subscribe('awa@example.com', 'footer')->getKey());
    }

    public function test_deleted_for_good_by_hand_by_emptying_or_after_thirty_days(): void
    {
        [$a, $b, $c] = Brand::factory()->count(3)->create()->all();
        collect([$a, $b, $c])->each->delete();

        Livewire::test(Trash::class, ['type' => 'brands'])->callAction(TestAction::make('forceDelete')->table($a));
        $this->assertModelMissing($a);

        Livewire::test(Trash::class, ['type' => 'brands'])->callAction(TestAction::make('empty')->table());
        $this->assertSame(0, Brand::withTrashed()->count());

        $old = Brand::factory()->create();
        $old->delete();
        $recent = Brand::factory()->create();
        $recent->delete();
        Brand::onlyTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(TrashRetention::DAYS + 1)]);

        $this->artisan('model:prune', ['--model' => [Brand::class]])->assertSuccessful();
        $this->assertModelMissing($old);
        $this->assertSoftDeleted($recent);
    }

    public function test_a_sub_category_comes_back_with_its_category(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $child->delete();
        $parent->delete();

        Livewire::test(Trash::class, ['type' => 'categories'])->callAction(TestAction::make('restore')->table($child));

        $this->assertFalse($child->fresh()->trashed());
        $this->assertFalse($parent->fresh()->trashed());
    }

    public function test_orders_are_restored_never_deleted_for_good_and_each_member_sees_their_own_types(): void
    {
        $order = Order::create([
            'number' => 'KM-261120-0001', 'status' => OrderStatus::Cancelled, 'payment_method' => PaymentMethod::CashOnDelivery,
            'payment_status' => PaymentStatus::Pending, 'customer_name' => 'Awa Koné', 'phone' => '+2250701020304',
            'commune_name' => 'Cocody', 'zone_name' => 'Zone 1', 'district' => 'Riviera',
            'subtotal' => 10000, 'shipping_fee' => 0, 'total' => 10000, 'terms_accepted_at' => now(),
        ]);
        $order->delete();

        Livewire::test(Trash::class, ['type' => 'orders'])
            ->assertCanSeeTableRecords([$order])
            ->assertSee('Jamais : conservé')
            ->assertActionHidden(TestAction::make('forceDelete')->table($order))
            ->callAction(TestAction::make('restore')->table($order));
        $this->assertFalse($order->fresh()->trashed());

        // A picker deletes nothing: no bin. A manager sees the catalogue and orders, not the team.
        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        $this->get(Trash::getUrl())->assertForbidden();

        $this->actingAs(User::factory()->staff(Role::Manager)->create());
        $this->get(Trash::getUrl())->assertOk()->assertSee('Marques')->assertSee('Commandes')->assertDontSee('Équipe');
        Livewire::test(Trash::class)->call('showType', 'team')->assertForbidden();
    }
}
