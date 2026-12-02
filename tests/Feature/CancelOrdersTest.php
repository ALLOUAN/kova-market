<?php

namespace Tests\Feature;

use App\Console\Commands\FinishDeploy;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Orders\OrderStatusManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * php artisan orders:cancel: test orders cancelled as from the back-office (stock back on sale), then put in the
 * trash; and asked for through an FTP deployment, since the hosting has no SSH.
 */
class CancelOrdersTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->staff(Role::SuperAdmin)->create();
        $this->product = Product::factory()->create(['price' => 10000, 'stock' => 5]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(FinishDeploy::directory());

        parent::tearDown();
    }

    public function test_orders_are_cancelled_with_their_stock_given_back_then_put_in_the_trash(): void
    {
        $first = $this->placeOrder();
        $second = $this->placeOrder();
        $this->assertSame(3, $this->product->defaultVariant->refresh()->stock);

        $this->artisan('orders:cancel', ['numbers' => [$first->number, $second->number], '--motif' => 'Commande de test', '--supprimer' => true])
            ->expectsOutputToContain("{$first->number} : annulée et mise à la corbeille.")
            ->assertSuccessful();

        foreach ([$first, $second] as $order) {
            $order = Order::withTrashed()->find($order->id);
            $this->assertSame(OrderStatus::Cancelled, $order->status);
            $this->assertTrue($order->trashed());
        }
        $this->assertSame(5, $this->product->defaultVariant->refresh()->stock);
        $this->assertSame(0, Order::count());
    }

    public function test_an_order_marked_delivered_by_mistake_goes_back_then_is_cancelled(): void
    {
        $order = $this->placeOrder();
        OrdersTable::process($order, OrderStatus::Delivered, app(OrderStatusManager::class), User::role(Role::SuperAdmin->value)->first());
        $this->assertSame([OrderStatus::Delivered, PaymentStatus::Paid], [$order->refresh()->status, $order->payment_status]);

        // Without --revenir: refused, nothing changes.
        $this->artisan('orders:cancel', ['numbers' => [$order->number], '--motif' => 'Test', '--supprimer' => true])->assertFailed();
        $this->assertSame(OrderStatus::Delivered, $order->refresh()->status);

        $this->artisan('orders:cancel', ['numbers' => [$order->number], '--motif' => 'Commande de test', '--supprimer' => true, '--revenir' => true])
            ->assertSuccessful();

        $order = Order::withTrashed()->find($order->id);
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertNotSame(PaymentStatus::Paid, $order->payment_status);
        $this->assertTrue($order->trashed());
        $this->assertSame(5, $this->product->defaultVariant->refresh()->stock);
    }

    public function test_a_reason_is_required_and_an_unknown_number_is_reported(): void
    {
        $this->artisan('orders:cancel', ['numbers' => ['KM-000000-0000']])->assertFailed();
        $this->artisan('orders:cancel', ['numbers' => ['KM-000000-0000'], '--motif' => 'Test'])
            ->expectsOutputToContain('KM-000000-0000 : introuvable')
            ->assertFailed();
    }

    public function test_only_permitted_one_off_commands_reach_the_server_through_a_deployment(): void
    {
        File::ensureDirectoryExists(FinishDeploy::directory());
        File::put(FinishDeploy::directory().'/pending', "nettoyage\nartisan inspire\n");

        // Refused before anything runs (no migration, no cache), whatever the environment.
        $this->artisan('deploy:finish')->assertFailed();
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/config.php'));

        $this->assertStringContainsString('inspire → REFUSÉ', File::get(FinishDeploy::directory().'/last.log'));
        $this->assertFileDoesNotExist(FinishDeploy::directory().'/pending');
    }

    private function placeOrder(): Order
    {
        $commune = DeliveryZone::firstOrCreate(['name' => 'Zone 1'], ['fee' => 0, 'delay_label' => 'J+1', 'is_active' => true])
            ->communes()->firstOrCreate(['name' => 'Cocody']);

        $this->flushSession();
        $this->defaultCookies = [];
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::query()->latest('id')->first()->token);
        $this->post('/commande', [
            'customer_name' => 'TEST', 'phone' => '0767392339', 'commune_id' => $commune->id,
            'district' => 'Test', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);

        return Order::query()->latest('id')->firstOrFail();
    }
}
