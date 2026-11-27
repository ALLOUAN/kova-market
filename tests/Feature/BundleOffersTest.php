<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Pages\OffersAndBundles;
use App\Filament\Resources\BundleOffers\BundleOfferResource;
use App\Filament\Resources\BundleOffers\Pages\CreateBundleOffer;
use App\Filament\Resources\BundleOffers\Pages\EditBundleOffer;
use App\Filament\Resources\BundleOffers\Pages\ListBundleOffers;
use App\Models\BundleOffer;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Catalog\BundleOffers;
use App\Services\Catalog\StockManager;
use App\Services\Checkout\PlaceOrder;
use Database\Seeders\DemoBundleOffersSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bundles as in EasySell: several products, each with its quantity, chosen together on the page of any of them at a
 * reduced price; in the cart as one group, discounted while whole; billed at the same price.
 */
class BundleOffersTest extends TestCase
{
    use RefreshDatabase;

    private Product $coffee;

    private Product $mug;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coffee = Product::factory()->create(['name' => 'Café torréfié', 'price' => 10000, 'stock' => 20, 'image' => 'assets/images/cafe.webp']);
        $this->mug = Product::factory()->create(['name' => 'Tasse en céramique', 'price' => 20000, 'stock' => 20, 'image' => 'assets/images/tasse.webp']);
    }

    public function test_the_product_page_offers_the_product_alone_or_the_bundle(): void
    {
        $this->bundle();

        $this->get($this->coffee->url())
            ->assertOk()
            ->assertSee('data-bundle-choice', false)
            ->assertSeeText('Prix normal')
            ->assertSeeText('LE PLUS POPULAIRE')
            ->assertSeeText('Le bundle complet')
            ->assertSeeText('Économisez 25 %')
            ->assertSeeText('×2')
            // 2 coffees (20 000) + 1 mug (20 000) = 40 000, −25 % = 30 000; the coffee at 7 500, the mug at 15 000.
            ->assertSeeText("30\u{00A0}000\u{00A0}FCFA")
            ->assertSeeText("40\u{00A0}000\u{00A0}FCFA")
            ->assertSeeText("7\u{00A0}500\u{00A0}FCFA");

        // Shown on the mug's page too, counted in the statistics.
        $this->get($this->mug->url())->assertSee('data-bundle-choice', false);
        $this->assertSame(2, (int) \DB::table('bundle_offer_views')->sum('views'));
    }

    public function test_a_bundle_goes_to_the_cart_as_one_group_and_is_billed_at_its_price(): void
    {
        $bundle = $this->bundle();

        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id])->assertRedirect();
        $cart = Cart::sole();
        $this->withCookie(CartManager::COOKIE, $cart->token);

        $lines = $cart->items()->get();
        $this->assertCount(2, $lines);
        $this->assertCount(1, $lines->pluck('bundle_group')->unique());
        $this->assertSame([2, 1], [$lines->firstWhere('product_variant_id', $this->coffee->defaultVariant->id)->quantity, $lines->firstWhere('product_variant_id', $this->mug->defaultVariant->id)->quantity]);

        $this->get('/panier')->assertOk()->assertSeeText('Bundle : Le bundle complet · Économisez 25 %')->assertSeeText("30\u{00A0}000\u{00A0}FCFA");

        $order = $this->order($cart);
        $this->assertSame(30000, $order->subtotal);
        $this->assertSame([$bundle->id, $bundle->id], $order->items->pluck('bundle_offer_id')->all());
        $this->assertSame(18, $this->coffee->defaultVariant->fresh()->stock);
    }

    public function test_a_broken_bundle_goes_back_to_normal_prices_and_removing_a_line_removes_the_bundle(): void
    {
        $bundle = $this->bundle();
        $cart = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDay()]);
        $this->withCookie(CartManager::COOKIE, $cart->token);
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id]);

        // A line taken out of the group by hand: the other one is at its normal price.
        $cart->items()->where('product_variant_id', $this->mug->defaultVariant->id)->delete();
        $this->get('/panier')->assertSeeText('Bundle incomplet : prix normal.')->assertSeeText("20\u{00A0}000\u{00A0}FCFA");

        // The cross of a bundle line removes the whole bundle; its quantity cannot be changed.
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id]);
        $line = $cart->items()->whereNotNull('bundle_group')->reorder('id', 'desc')->first();
        $this->patch(route('cart.items.update', $line), ['quantity' => 9]);
        $this->assertSame(1, $line->fresh()->quantity);
        $this->delete(route('cart.items.destroy', $line));
        $this->assertSame(1, CartItem::count());

        // The product alone stays its own line, never merged into a bundle.
        $this->post('/panier/articles', ['variant_id' => $this->coffee->defaultVariant->id, 'quantity' => 1]);
        $this->assertSame(1, $cart->items()->whereNull('bundle_group')->count());
    }

    public function test_an_amount_off_and_the_variant_chosen_for_each_product(): void
    {
        $black = app(StockManager::class)->createVariant($this->mug, ['sku' => 'TASSE-NOIRE', 'price' => 24000], 5);
        $bundle = $this->bundle(['discount_type' => BundleOffer::AMOUNT, 'discount_value' => 4000]);
        $mugItem = $bundle->items->firstWhere('product_id', $this->mug->id);

        $this->get($this->coffee->url())->assertSee('name="bundle_variants['.$mugItem->id.']"', false)->assertSeeText('Économisez 4 000 FCFA');

        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id, 'bundle_variants' => [$mugItem->id => $black->id]]);
        $this->assertTrue(CartItem::where('product_variant_id', $black->id)->exists());

        // 2 × 10 000 + 24 000 = 44 000, −4 000 = 40 000.
        $order = $this->order(Cart::sole());
        $this->assertSame(40000, $order->subtotal);

        // Variants switched off: the default ones, whatever is sent.
        $bundle->update(['disable_variants' => true]);
        $this->app->forgetScopedInstances();
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id, 'bundle_variants' => [$mugItem->id => $black->id]]);
        $this->assertTrue(CartItem::where('product_variant_id', $this->mug->defaultVariant->id)->exists());
    }

    public function test_a_bundle_priced_in_total_or_product_by_product(): void
    {
        // The whole bundle at 32 000 instead of 40 000: −20 %, shared over the products.
        $bundle = $this->bundle(['discount_type' => BundleOffer::FIXED_PRICE, 'discount_value' => 32000]);
        $this->get($this->coffee->url())->assertSeeText("32\u{00A0}000\u{00A0}FCFA")->assertSeeText('Économisez 20 %');
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id]);
        $this->assertSame(32000, $this->order(Cart::sole())->subtotal);

        // Each product at its own price: coffee 8 000 (× 2), mug 15 000 = 31 000; a price above normal is capped.
        $this->app->forgetScopedInstances();
        $bundle->update(['discount_type' => BundleOffer::ITEM_PRICES]);
        $bundle->items()->where('product_id', $this->coffee->id)->update(['price' => 8000]);
        $bundle->items()->where('product_id', $this->mug->id)->update(['price' => 15000]);
        $this->get($this->mug->url())->assertSeeText("31\u{00A0}000\u{00A0}FCFA")->assertSeeText("8\u{00A0}000\u{00A0}FCFA");

        $this->app->forgetScopedInstances();
        $bundle->items()->where('product_id', $this->mug->id)->update(['price' => 99000]);
        $this->assertSame(36000, app(BundleOffers::class)->prices($bundle->fresh('items.product.variants', 'items.product.defaultVariant'))['total']);
    }

    public function test_an_inactive_or_unsellable_bundle_is_not_offered(): void
    {
        $bundle = $this->bundle(['is_active' => false]);
        $this->get($this->coffee->url())->assertDontSee('data-bundle-choice', false);
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id])->assertSessionHas('cart_error');

        $bundle->update(['is_active' => true]);
        $this->mug->update(['is_active' => false]);
        $this->get($this->coffee->url())->assertDontSee('data-bundle-choice', false);
    }

    public function test_a_pack_of_the_catalogue_can_be_part_of_a_bundle(): void
    {
        $pack = Product::factory()->create(['name' => 'Pack petit-déjeuner', 'price' => 30000, 'stock' => 0, 'is_bundle' => true]);
        $pack->bundleItems()->create(['product_variant_id' => $this->coffee->defaultVariant->id, 'quantity' => 2, 'position' => 1]);
        app(StockManager::class)->refreshPack($pack);
        $pack->refresh();
        $bundle = BundleOffer::factory()->withProducts([[$pack, 1], [$this->mug, 1]])->create();

        $this->get($pack->url())->assertOk()->assertSee('data-bundle-choice', false);

        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id])->assertSessionHas('cart_status');
        $cart = Cart::whereNull('user_id')->latest('id')->firstOrFail();
        $order = $this->order($cart);
        $this->assertSame(2, $order->items->whereNotNull('bundle_offer_id')->count());
    }

    public function test_the_back_office_creates_a_bundle_and_lists_it_with_its_figures(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        $this->get(OffersAndBundles::getUrl())->assertSee(BundleOfferResource::getUrl('create'), false);
        $this->get(BundleOfferResource::getUrl('create'))->assertOk()->assertSeeText('Aperçu en direct');

        Livewire::test(CreateBundleOffer::class)
            ->fillForm([
                'name' => 'Café + tasse',
                'items' => [['product_id' => $this->coffee->id, 'quantity' => 2], ['product_id' => $this->mug->id, 'quantity' => 1]],
                'discount_type' => BundleOffer::PERCENT,
                'discount_value' => 25,
                'placements' => [BundleOffer::PLACEMENT_PRODUCT, BundleOffer::PLACEMENT_HOME],
            ])
            ->assertSeeText("30\u{00A0}000\u{00A0}FCFA")
            ->call('create')
            ->assertHasNoFormErrors();

        $bundle = BundleOffer::sole();
        $this->assertSame([2, 1], $bundle->items->pluck('quantity')->all());

        // "Prix par produit": the prices start at the normal ones, and the preview follows the price typed.
        $this->actingAs(User::factory()->staff(Role::Manager)->create());
        $editor = Livewire::test(EditBundleOffer::class, ['record' => $bundle->getRouteKey()])
            ->fillForm(['discount_type' => BundleOffer::ITEM_PRICES]);
        $this->assertSame([10000, 20000], collect($editor->get('data.items'))->pluck('price')->map(fn ($price) => (int) $price)->values()->all());

        $key = collect($editor->get('data.items'))->search(fn ($row) => (int) $row['product_id'] === $this->mug->id);

        // A price out of all proportion is refused with a message, never sent to the database.
        $editor->set("data.items.{$key}.price", 1_000_000_000_000)->call('save')->assertHasFormErrors(["items.{$key}.price"]);

        // Above the normal price (20 000): warned while typing, refused on saving.
        $editor->set("data.items.{$key}.price", 25000)
            ->assertSeeText('Plus cher que le prix normal')
            ->call('save')
            ->assertHasFormErrors(["items.{$key}.price"]);

        // "12 000" typed with a space is read as 12000.
        $editor->set("data.items.{$key}.price", '12 000')->call('save')->assertHasNoFormErrors();
        $this->assertSame(12000, $bundle->items()->where('product_id', $this->mug->id)->value('price'));

        $editor->set("data.items.{$key}.price", 12000)
            ->assertSeeText("32\u{00A0}000\u{00A0}FCFA")
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(12000, $bundle->items()->where('product_id', $this->mug->id)->value('price'));

        Livewire::test(ListBundleOffers::class)->assertSeeText('Café + tasse')->assertSeeText('Appliqué à 2 produits')->assertSeeText('0 affichages')
            ->callAction(TestAction::make('duplicate')->table($bundle))
            ->assertNotified('Bundle dupliqué (désactivé)');

        $copy = BundleOffer::firstWhere('name', 'Café + tasse (copie)');
        $this->assertFalse($copy->is_active);
        $this->assertSame([2, 1], $copy->items->pluck('quantity')->all());

        // Shown on the home page carousel as well.
        $this->get(route('home'))->assertSeeText('Choisir ce bundle');

        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        $this->get(BundleOfferResource::getUrl('index'))->assertForbidden();
    }

    public function test_the_demo_seeder_makes_bundles_from_the_catalogue_and_can_run_again(): void
    {
        Product::factory()->count(4)->create(['price' => 10000, 'stock' => 20, 'image' => 'assets/images/p.webp']);

        $this->seed(DemoBundleOffersSeeder::class);
        $this->seed(DemoBundleOffersSeeder::class);

        $this->assertSame(['Duo best-sellers', 'Pack famille', 'Trio malin'], BundleOffer::orderBy('name')->pluck('name')->all());
        $this->assertSame([2, 2, 3], BundleOffer::orderBy('name')->withCount('items')->pluck('items_count')->all());
        $this->assertSame(BundleOffer::AMOUNT, BundleOffer::firstWhere('name', 'Trio malin')->discount_type);

        $product = BundleOffer::firstWhere('name', 'Duo best-sellers')->items->first()->product;
        $this->get($product->url())->assertOk()->assertSeeText('Le duo gagnant');
        $this->get(route('home'))->assertSeeText('Choisir ce bundle');
    }

    /**
     * Coffee × 2 and mug × 1, −25 % by default.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function bundle(array $attributes = []): BundleOffer
    {
        return BundleOffer::factory()->withProducts([[$this->coffee, 2], [$this->mug, 1]])->create($attributes)->load('items');
    }

    private function order(Cart $cart): Order
    {
        $commune = DeliveryZone::firstOrCreate(['name' => 'Zone 1'], ['fee' => 1500, 'is_active' => true])->communes()->firstOrCreate(['name' => 'Cocody']);

        return app(PlaceOrder::class)->handle($cart->fresh(), [
            'customer_name' => 'Koffi Yao', 'phone' => '+2250701020304', 'email' => null, 'commune_id' => $commune->id,
            'destination_city' => null, 'district' => 'Riviera', 'landmark' => null, 'note' => null,
            'payment_method' => PaymentMethod::CashOnDelivery->value, 'marketing_opt_in' => false,
        ]);
    }
}
