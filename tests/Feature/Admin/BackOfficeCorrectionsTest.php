<?php

namespace Tests\Feature\Admin;

use App\Enums\DeliveryMode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Filament\Resources\AbandonedCarts\Pages\ListAbandonedCarts;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\User;
use App\Services\Cart\AbandonedCarts;
use App\Services\Catalog\StockManager;
use App\Services\Catalog\VariantGenerator;
use App\Services\Checkout\OrderNumberGenerator;
use App\Services\Checkout\PlaceOrder;
use App\Services\Delivery\DeliveryDispatcher;
use App\Services\Orders\OrderStatusManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The back-office corrections of November 2026, end to end: bulk selections and their limits, orders processed
 * in bulk on both delivery flows, site-wide order numbers, stock tracking through to the order, variants made from
 * free options in the product page, hidden categories and brands everywhere on the storefront, abandoned carts.
 */
class BackOfficeCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->manager = User::factory()->staff(Role::Manager)->create();
        $this->actingAs($this->manager);
    }

    // Orders

    public function test_bulk_processing_follows_the_interior_flow_and_stops_at_the_chosen_stage(): void
    {
        $interior = $this->order(interior: true);
        $abidjan = $this->order();
        $statuses = app(OrderStatusManager::class);
        $statuses->move($abidjan, OrderStatus::Confirmed, $this->manager);
        $statuses->move($abidjan->fresh(), OrderStatus::Preparing, $this->manager);

        // "En livraison" means "Expédiée" for the interior; an order already past "Confirmée" is not moved back.
        Livewire::test(ListOrders::class)
            ->selectTableRecords([$interior->getKey()])
            ->callAction(TestAction::make('processSelected')->table()->bulk(), ['target' => OrderStatus::OutForDelivery->value]);
        Livewire::test(ListOrders::class)
            ->selectTableRecords([$abidjan->getKey()])
            ->callAction(TestAction::make('processSelected')->table()->bulk(), ['target' => OrderStatus::Confirmed->value]);

        $this->assertSame(OrderStatus::Shipped, $interior->fresh()->status);
        $this->assertSame(OrderStatus::Preparing, $abidjan->fresh()->status);

        Livewire::test(ListOrders::class)
            ->selectTableRecords([$interior->getKey(), $abidjan->getKey()])
            ->callAction(TestAction::make('processSelected')->table()->bulk(), ['target' => OrderStatus::Delivered->value]);

        $this->assertSame([OrderStatus::Delivered, OrderStatus::Delivered], [$interior->fresh()->status, $abidjan->fresh()->status]);
    }

    public function test_selected_orders_are_given_to_one_courier_at_once(): void
    {
        $courierUser = User::factory()->create(['name' => 'Moussa Diallo', 'phone' => '0701010101']);
        $courierUser->assignRole(Role::Courier->value);
        $courier = $courierUser->courier()->create(['transport' => 'moto']);
        [$first, $second] = [$this->order(), $this->order()];
        $interior = $this->order(interior: true);
        $cancelled = $this->order();
        app(OrderStatusManager::class)->move($cancelled, OrderStatus::Cancelled, $this->manager, 'Doublon');

        Livewire::test(ListOrders::class)
            ->selectTableRecords([$first->getKey(), $second->getKey(), $interior->getKey(), $cancelled->getKey()])
            ->callAction(TestAction::make('assignSelected')->table()->bulk(), ['courier_id' => $courier->id])
            ->assertNotified();

        // Received orders are confirmed on the way; the interior and cancelled ones stay aside.
        $this->assertSame([$courier->id, $courier->id], [$first->fresh()->courier_id, $second->fresh()->courier_id]);
        $this->assertSame([OrderStatus::Confirmed, OrderStatus::Confirmed], [$first->fresh()->status, $second->fresh()->status]);
        $this->assertNull($interior->fresh()->courier_id);
        $this->assertNull($cancelled->fresh()->courier_id);

        $received = $this->order();
        Livewire::test(ListOrders::class)
            ->selectTableRecords([$received->getKey()])
            ->callAction(TestAction::make('assignSelected')->table()->bulk(), ['courier_id' => $courier->id, 'confirm_received' => false]);
        $this->assertSame([null, OrderStatus::Received], [$received->fresh()->courier_id, $received->fresh()->status]);
        $this->assertArrayHasKey($courier->id, app(DeliveryDispatcher::class)->bulkCourierOptions());

        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        Livewire::test(ListOrders::class)->assertActionHidden(TestAction::make('assignSelected')->table()->bulk());
    }

    public function test_a_picker_cannot_process_orders_in_bulk_and_lists_offer_one_row_per_page(): void
    {
        $this->actingAs(User::factory()->staff(Role::Picker)->create());

        Livewire::test(ListOrders::class)
            ->assertActionHidden(TestAction::make('processSelected')->table()->bulk())
            ->set('tableRecordsPerPage', 1)
            ->assertSet('tableRecordsPerPage', 1);

        $this->assertSame([1, 5, 10, 25, 50, 100], Livewire::test(ListOrders::class)->instance()->getTable()->getPaginationPageOptions());
    }

    public function test_existing_orders_are_renumbered_by_their_rank_on_the_site(): void
    {
        $first = $this->order();
        $second = $this->order();
        // Former daily numbers: two days, each starting again at 0001.
        Order::whereKey($first->id)->update(['number' => 'KM-261020-0001', 'created_at' => '2026-10-20 10:00:00']);
        Order::whereKey($second->id)->update(['number' => 'KM-261021-0001', 'created_at' => '2026-10-21 09:00:00']);
        $second->delete();

        (require database_path('migrations/2026_11_11_164845_renumber_orders_site_wide.php'))->up();

        $this->assertSame('KM-261020-0001', $first->fresh()->number);
        $this->assertSame('KM-261021-0002', Order::withTrashed()->find($second->id)->number);
        $this->assertSame('KM-'.now()->format('ymd').'-0003', app(OrderNumberGenerator::class)->next());
    }

    // Stock tracking

    public function test_a_product_created_without_stock_tracking_is_ordered_beyond_any_stock(): void
    {
        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Tableau sur mesure',
                'slug' => 'tableau-sur-mesure',
                'category_id' => Category::factory()->create()->id,
                'price' => 15000,
                'track_stock' => false,
                'image' => UploadedFile::fake()->image('tableau.jpg'),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('slug', 'tableau-sur-mesure')->firstOrFail();
        $this->assertFalse($product->track_stock);
        $this->assertFalse($product->isSoldOut());

        $order = $this->order(product: $product, quantity: 40);

        $this->assertSame(40, $order->items->sole()->quantity);
        $this->assertSame(StockManager::UNTRACKED_STOCK, $product->defaultVariant->fresh()->stock);

        // Cancelling gives nothing back: there is nothing to give back.
        app(OrderStatusManager::class)->move($order, OrderStatus::Cancelled, $this->manager, 'Test');
        $this->assertSame(StockManager::UNTRACKED_STOCK, $product->defaultVariant->fresh()->stock);
    }

    public function test_products_are_put_online_offline_and_untracked_in_bulk(): void
    {
        [$first, $second] = Product::factory()->count(2)->create(['stock' => 4]);

        Livewire::test(ListProducts::class)
            ->selectTableRecords([$first->getKey(), $second->getKey()])
            ->callAction(TestAction::make('unpublishSelected')->table()->bulk())
            ->selectTableRecords([$first->getKey()])
            ->callAction(TestAction::make('untrackSelected')->table()->bulk());

        $this->assertSame([false, false], [$first->fresh()->is_active, $second->fresh()->is_active]);
        $this->assertFalse($first->fresh()->track_stock);
        $this->assertSame(4, $first->defaultVariant->fresh()->stock_before_untracked);

        Livewire::test(ListProducts::class)
            ->selectTableRecords([$first->getKey()])
            ->callAction(TestAction::make('trackSelected')->table()->bulk())
            ->callAction(TestAction::make('publishSelected')->table()->bulk());

        $this->assertSame(4, $first->defaultVariant->fresh()->stock);
        $this->assertNull($first->defaultVariant->fresh()->stock_before_untracked);
    }

    // Variants

    public function test_the_options_button_creates_the_variants_and_a_new_value_is_created_inline(): void
    {
        $product = Product::factory()->create(['price' => 7000, 'stock' => 3]);

        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->callAction(TestAction::make('options')->table(), [
                'options' => [['name' => 'MODELE', 'values' => ['2XL', 'COU ROND', '2XL COU V', 'WOGNIN TU FATIQUES']]],
                'price' => 7000,
                'opening_stock' => 2,
                'replace_single' => false,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('4 variante(s) créée(s)');

        $this->assertSame(5, $product->variants()->count());
        $this->assertSame(['2XL', 'COU ROND', '2XL COU V', 'WOGNIN TU FATIQUES'], ProductAttribute::firstWhere('name', 'MODELE')->values->pluck('value')->all());
        $this->assertSame(3 + 4 * 2, $product->fresh()->stock);

        // The variant form creates a value that does not exist yet, with its option.
        $id = Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->instance();
        $this->assertNotNull($id);
        $value = app(VariantGenerator::class)->value('Couleur', 'Bleu nuit');
        $this->assertSame(['Couleur', 'Bleu nuit'], [$value->attribute->name, $value->value]);
        $this->assertSame($value->id, app(VariantGenerator::class)->value('couleur', 'BLEU NUIT')->id);
        $this->assertSame(1, AttributeValue::query()->where('value', 'Bleu nuit')->count());
    }

    public function test_a_single_variant_already_ordered_is_kept_when_options_are_added(): void
    {
        $product = Product::factory()->create(['price' => 7000, 'stock' => 3]);
        $this->order(product: $product);

        app(VariantGenerator::class)->generate($product, [['name' => 'Taille', 'values' => ['S', 'M']]], 7000, replaceSingle: true);

        $this->assertSame(3, $product->variants()->count());
        $this->assertTrue($product->defaultVariant->fresh()->is_default);
    }

    // Visibility on the storefront

    public function test_hidden_categories_and_brands_leave_menus_listings_sitemap_and_api(): void
    {
        Storage::fake('local');
        $visible = Category::factory()->create(['name' => 'Audio visible', 'slug' => 'audio']);
        $hidden = Category::factory()->create(['name' => 'Rayon caché', 'slug' => 'cache']);
        $brand = Brand::factory()->create(['name' => 'Marque cachée', 'slug' => 'marque-cachee']);
        Product::factory()->for($visible)->create(['name' => 'Casque visible', 'brand_id' => $brand->id]);
        Product::factory()->for($hidden)->create(['name' => 'Produit caché']);
        $hidden->setVisibility(false);
        $brand->update(['is_visible' => false]);

        $this->get('/boutique')->assertOk()->assertSeeText('Casque visible')->assertDontSeeText('Produit caché')->assertDontSeeText('Rayon caché');
        $this->get(route('home'))->assertOk()->assertDontSeeText('Rayon caché');

        $this->artisan('seo:sitemap')->assertSuccessful();
        $this->get('/sitemap.xml')->assertDontSee('/categorie/cache', false)->assertDontSee('/marque/marque-cachee', false)->assertSee('/categorie/audio', false);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonMissing(['slug' => 'cache'])->assertJsonFragment(['slug' => 'audio']);
        $this->getJson('/api/v1/brands')->assertOk()->assertJsonMissing(['slug' => 'marque-cachee']);
    }

    public function test_the_switch_of_the_categories_list_hides_a_category_with_its_sub_categories(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);

        Livewire::test(ListCategories::class)
            ->call('updateTableColumnState', 'is_visible', (string) $parent->getKey(), false);

        $this->assertFalse($parent->fresh()->is_visible);
        $this->assertFalse($child->fresh()->is_visible);
    }

    // Customers and payments

    public function test_selected_customers_and_payments_are_exported(): void
    {
        $customer = User::factory()->customer()->create(['name' => 'Awa Koné']);
        $order = $this->order();
        Payment::create([
            'order_id' => $order->id, 'provider' => 'cinetpay', 'merchant_transaction_id' => 'KM-PAY-1', 'amount' => $order->total,
            'currency' => 'XOF', 'status' => TransactionStatus::Succeeded, 'operator' => 'WAVE', 'paid_at' => now(),
        ]);

        $customers = Livewire::test(ListCustomers::class);
        $customers->selectTableRecords([$customer->getKey()])
            ->callAction(TestAction::make('exportSelected')->table()->bulk())
            ->assertFileDownloaded('clients-'.now()->format('Y-m-d').'.csv');
        Livewire::test(ListCustomers::class)
            ->selectTableRecords([$customer->getKey()])
            ->callAction(TestAction::make('metaAudience')->table()->bulk())
            ->assertFileDownloaded('audience-clients-'.now()->format('Y-m-d').'.csv');

        Livewire::test(ListPayments::class)
            ->selectTableRecords([Payment::sole()->getKey()])
            ->callAction(TestAction::make('exportSelected')->table()->bulk())
            ->assertFileDownloaded('paiements-'.now()->format('Y-m-d').'.csv');

        // A finished payment is not sent to CinetPay again.
        Livewire::test(ListPayments::class)
            ->selectTableRecords([Payment::sole()->getKey()])
            ->callAction(TestAction::make('checkSelected')->table()->bulk())
            ->assertNotified('0 paiement(s) vérifié(s)');
    }

    // Abandoned carts

    public function test_an_ordered_cart_leaves_the_abandoned_carts_and_tabs_sort_the_rest(): void
    {
        $product = Product::factory()->create(['price' => 10000, 'stock' => 10]);
        $reachable = $this->abandonedCart($product, ['contact_phone' => '+2250701020304']);
        $anonymous = $this->abandonedCart($product);
        $reminded = $this->abandonedCart($product, ['contact_phone' => '+2250505050505', 'reminded_at' => now()]);
        $ordered = $this->abandonedCart($product, ['contact_phone' => '+2250707070707']);
        $this->order(product: $product, cart: $ordered);

        Livewire::test(ListAbandonedCarts::class)
            ->assertCanSeeTableRecords([$reachable])
            ->assertCanNotSeeTableRecords([$anonymous, $reminded, $ordered])
            ->set('activeTab', 'anonymous')
            ->assertCanSeeTableRecords([$anonymous])
            ->assertCanNotSeeTableRecords([$reachable])
            ->set('activeTab', 'reminded')
            ->assertCanSeeTableRecords([$reminded])
            ->set('activeTab', 'all')
            ->assertCanNotSeeTableRecords([$ordered])
            ->selectTableRecords([$anonymous->getKey()])
            ->callAction(TestAction::make('emptySelected')->table()->bulk())
            ->assertCanNotSeeTableRecords([$anonymous]);

        $this->assertSame(0, $ordered->fresh()->reminders_count);
        $this->assertNull($ordered->fresh()->checkout_started_at);
    }

    public function test_an_account_cart_reminder_asks_to_sign_in_first(): void
    {
        $product = Product::factory()->create();
        $customer = User::factory()->customer()->create();
        $cart = $this->abandonedCart($product, ['user_id' => $customer->id]);
        auth()->logout();

        $this->get(route('cart.resume', $cart->token))->assertRedirect(route('home', ['connexion' => 1]));
        $this->assertSame(route('cart.show'), session('url.intended'));

        $this->actingAs($customer)->get(route('cart.resume', $cart->token))->assertRedirect(route('cart.show'));
        $this->get(route('cart.resume', fake()->uuid()))->assertRedirect(route('cart.show'));
    }

    public function test_the_contact_is_ignored_without_a_cart_and_the_preview_shows_the_message(): void
    {
        auth()->logout();
        $this->postJson(route('cart.contact'), ['phone' => '0701020304'])->assertOk();
        $this->assertSame(0, Cart::count());

        $this->actingAs($this->manager);
        $cart = $this->abandonedCart(Product::factory()->create(['name' => 'Lampe']), ['contact_name' => 'Yao Koffi', 'contact_phone' => '+2250701020304']);

        Livewire::test(ListAbandonedCarts::class)
            ->assertActionVisible(TestAction::make('preview')->table($cart))
            ->mountAction(TestAction::make('preview')->table($cart))
            ->assertActionMounted(TestAction::make('preview')->table($cart));

        $message = app(AbandonedCarts::class)->message($cart->load('items.variant.product'));
        $this->assertStringStartsWith('Bonjour Yao 👋', $message);
        $this->assertStringContainsString('« Lampe »', $message);
        $this->assertStringContainsString(route('cart.resume', $cart->token), $message);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function abandonedCart(Product $product, array $attributes = []): Cart
    {
        $cart = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDays(30), ...$attributes]);
        $cart->items()->create(['product_variant_id' => $product->defaultVariant->id, 'quantity' => 1]);
        DB::table('carts')->where('id', $cart->id)->update(['updated_at' => now()->subHours(3)]);

        return $cart->fresh();
    }

    private function order(?Product $product = null, int $quantity = 1, bool $interior = false, ?Cart $cart = null): Order
    {
        $product ??= Product::factory()->create(['price' => 20000, 'stock' => 50]);
        $zone = $interior
            ? DeliveryZone::firstOrCreate(['name' => 'Intérieur du pays'], ['fee' => 5000, 'is_active' => true, 'delivery_mode' => DeliveryMode::Interior])
            : DeliveryZone::firstOrCreate(['name' => 'Zone 1'], ['fee' => 1500, 'is_active' => true]);
        $commune = $zone->communes()->firstOrCreate(['name' => $interior ? 'Intérieur' : 'Cocody']);

        if ($cart === null) {
            $cart = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDay()]);
            $cart->items()->create(['product_variant_id' => $product->defaultVariant->id, 'quantity' => $quantity]);
        }

        return app(PlaceOrder::class)->handle($cart, [
            'customer_name' => 'Koffi Yao', 'phone' => '+2250701020304', 'email' => null, 'commune_id' => $commune->id,
            'destination_city' => $interior ? 'Bouaké' : null,
            'district' => 'Riviera', 'landmark' => null, 'note' => null,
            'payment_method' => PaymentMethod::CashOnDelivery->value, 'marketing_opt_in' => false,
        ]);
    }
}
