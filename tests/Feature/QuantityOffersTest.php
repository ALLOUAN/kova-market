<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\SaleUnit;
use App\Filament\Pages\OffersAndBundles;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\QuantityOffers\Pages\CreateQuantityOffer;
use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use App\Models\Cart;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Catalog\QuantityOffers;
use App\Services\Checkout\PlaceOrder;
use Database\Seeders\DemoOffersAndBundlesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Offres et bundles": quantity offers lower the unit price from a number of articles, the same in the cart and in
 * the order, and are chosen on the product page.
 */
class QuantityOffersTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::factory()->create(['name' => 'Gourde isotherme', 'price' => 10000, 'stock' => 50]);
    }

    public function test_the_tier_reached_lowers_the_price_in_the_cart_and_in_the_order(): void
    {
        QuantityOffer::factory()->create()->products()->attach($this->product);

        $order = $this->order(3);

        // 3 articles: −15 % on each, 8 500 instead of 10 000.
        $this->assertSame([8500, 25500], [$order->items->sole()->unit_price, $order->items->sole()->line_total]);
        $this->assertSame(25500, $order->subtotal);

        $offers = app(QuantityOffers::class);
        $variant = $this->product->defaultVariant;
        $this->assertSame([10000, 9000, 8500, 8500], [$offers->unitPrice($variant, 1), $offers->unitPrice($variant, 2), $offers->unitPrice($variant, 3), $offers->unitPrice($variant, 7)]);
    }

    public function test_an_amount_off_a_product_offer_wins_over_a_general_one_and_dates_and_switch_apply(): void
    {
        QuantityOffer::factory()->forAllProducts()->create();
        QuantityOffer::factory()->create(['tiers' => [['quantity' => 2, 'type' => QuantityOffer::AMOUNT, 'value' => 1500, 'badge' => null]]])
            ->products()->attach($this->product);
        $other = Product::factory()->create(['price' => 20000, 'stock' => 10]);
        $weighed = Product::factory()->create(['price' => 1000, 'stock' => 10000, 'sale_unit' => SaleUnit::Kilogram]);

        $offers = new QuantityOffers;
        $this->assertSame(8500, $offers->unitPrice($this->product->defaultVariant, 2));
        $this->assertSame(18000, $offers->unitPrice($other->defaultVariant, 2));
        $this->assertNull($offers->offerFor($weighed));

        QuantityOffer::query()->update(['ends_at' => now()->subDay()]);
        $this->assertSame(10000, (new QuantityOffers)->unitPrice($this->product->defaultVariant, 2));

        QuantityOffer::query()->update(['ends_at' => null, 'is_active' => false]);
        $this->assertSame(20000, (new QuantityOffers)->unitPrice($other->defaultVariant, 3));
    }

    public function test_the_product_page_offers_the_tiers_and_the_cart_says_the_offer_applies(): void
    {
        QuantityOffer::factory()->create(['name' => 'Achetez plus, payez moins'])->products()->attach($this->product);

        $this->get($this->product->url())
            ->assertOk()
            ->assertSeeText('Achetez plus, payez moins')
            ->assertSeeText('−10 % sur chaque article')
            ->assertSeeText('Le plus populaire')
            ->assertSeeText("18\u{00A0}000\u{00A0}FCFA");

        $this->post('/panier/articles', ['variant_id' => $this->product->defaultVariant->id, 'quantity' => 2]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token)
            ->get('/panier')
            ->assertSeeText('Offre appliquée : −10 % sur chaque article (offre dès 2)')
            ->assertSeeText("18\u{00A0}000\u{00A0}FCFA");
    }

    public function test_the_back_office_creates_offers_from_the_offers_and_bundles_page(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        $this->get(OffersAndBundles::getUrl())->assertOk()->assertSeeText('Offres de quantité')->assertSeeText('Bundles')->assertSee(QuantityOfferResource::getUrl('create'), false);

        Livewire::test(CreateQuantityOffer::class)
            ->fillForm([
                'name' => 'Lot gourdes',
                'applies_to_all' => false,
                'products' => [$this->product->id],
                'tiers' => [['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 20, 'badge' => 'Top'], ['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 25, 'badge' => null]],
            ])
            ->call('create')
            ->assertHasFormErrors(['tiers']);

        Livewire::test(CreateQuantityOffer::class)
            ->fillForm([
                'name' => 'Lot gourdes',
                'applies_to_all' => false,
                'products' => [$this->product->id],
                'tiers' => [['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 20, 'badge' => 'Top']],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(8000, (new QuantityOffers)->unitPrice($this->product->defaultVariant, 2));

        // A picker does not manage the catalogue.
        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        $this->get(OffersAndBundles::getUrl())->assertForbidden();
    }

    public function test_the_demo_seeder_makes_offers_and_bundles_from_the_catalogue_and_can_run_again(): void
    {
        $category = Category::factory()->create();
        Product::factory()->count(3)->for($category)->create(['price' => 10000, 'stock' => 20]);

        $this->seed(DemoOffersAndBundlesSeeder::class);
        $this->seed(DemoOffersAndBundlesSeeder::class);

        $this->assertSame(['Achetez plus, payez moins', 'Lot malin', 'Offre famille'], QuantityOffer::orderBy('name')->pluck('name')->all());
        $this->assertSame(1000, QuantityOffer::firstWhere('name', 'Lot malin')->sortedTiers()[0]['value']);

        $pack = Product::where('is_bundle', true)->sole();
        $this->assertCount(3, $pack->bundleItems);
        $this->assertSame([25500, 30000], [$pack->defaultVariant->price, $pack->defaultVariant->compare_at_price]);
        $this->assertSame(20, $pack->defaultVariant->fresh()->stock);
        $this->get($pack->url())->assertOk();
    }

    public function test_offers_and_bundles_turn_in_a_carousel_where_the_closing_banner_stands(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('data-offers-carousel', false);

        $this->product->update(['image' => 'assets/images/product/gourde.webp']);
        Product::factory()->count(2)->for(Category::factory())->create(['price' => 5000, 'stock' => 9]);
        $this->seed(DemoOffersAndBundlesSeeder::class);
        // Only the bundle of the demo, and one offer on the gourde.
        QuantityOffer::query()->delete();
        QuantityOffer::factory()->create(['name' => 'Gourdes en lot'])->products()->attach($this->product);
        // (The offers are read once per request: a new request in the shop, not the first one's reading.)
        $this->app->forgetScopedInstances();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-offers-carousel', false)
            ->assertSeeText('Ajouter le bundle')
            ->assertSeeText('Offre de quantité')
            ->assertSeeText('−15 % dès 3 articles')
            // The offer's choices for the pictured product, as on its page, each one opening it with its quantity.
            ->assertSeeText('Le plus populaire')
            ->assertSeeText('−10 %')
            ->assertSeeText("18\u{00A0}000\u{00A0}FCFA")
            ->assertSeeText("25\u{00A0}500\u{00A0}FCFA")
            ->assertSeeText('Touchez une quantité : elle va directement au panier.')
            ->assertSee('name="variant_id" value="'.$this->product->defaultVariant->id.'"', false)
            ->assertSee('name="quantity" value="3"', false);

        // A tier touched on the home page puts that quantity in the cart, at the offer's price.
        $this->postJson('/panier/articles', ['variant_id' => $this->product->defaultVariant->id, 'quantity' => 3, 'open' => 'sidenav'])
            ->assertOk()
            ->assertJsonPath('total', "25\u{00A0}500\u{00A0}FCFA");

        // A product with variants opens on its page instead, the tier picked.
        $this->product->forceFill(['variants_count' => 2])->saveQuietly();
        $this->get(route('home'))
            ->assertSee($this->product->url().'?quantite=3', false)
            ->assertSeeText('Touchez une quantité, puis choisissez votre modèle');

        $this->get($this->product->url().'?quantite=3')
            ->assertOk()
            ->assertSee('value="3" data-offer-quantity checked', false)
            ->assertSee('name="quantity" value="3"', false);
        $this->get($this->product->url().'?quantite=7')->assertSee('value="1" data-offer-quantity checked', false);

        // Switched off, the offer leaves the carousel.
        QuantityOffer::query()->update(['is_active' => false]);
        $this->get(route('home'))->assertDontSeeText('Offre de quantité');
    }

    public function test_a_product_page_offers_the_bundles_it_belongs_to_and_adds_one_to_the_cart(): void
    {
        $this->product->update(['image' => 'assets/images/product/gourde.webp']);
        Product::factory()->for(Category::factory())->create(['price' => 5000, 'stock' => 9]);
        $this->product->update(['category_id' => Product::latest('id')->first()->category_id]);
        $this->seed(DemoOffersAndBundlesSeeder::class);
        $pack = Product::where('is_bundle', true)->sole();
        $alone = Product::factory()->create(['stock' => 3]);

        $this->get($this->product->url())
            ->assertOk()
            ->assertSeeText('Achetez-le en bundle')
            ->assertSeeText($pack->name)
            ->assertSeeText("12\u{00A0}800\u{00A0}FCFA")
            ->assertSeeText('−15 %');
        $this->get($alone->url())->assertOk()->assertDontSeeText('Achetez-le en bundle');

        $this->post('/panier/articles', ['variant_id' => $pack->defaultVariant->id, 'quantity' => 1])->assertRedirect();
        $this->assertSame($pack->defaultVariant->id, Cart::sole()->items()->sole()->product_variant_id);
    }

    public function test_the_barcode_typed_on_a_new_product_goes_to_its_variant(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Livre de cuisine',
                'slug' => 'livre-de-cuisine',
                'category_id' => Category::factory()->create()->id,
                'price' => 12000,
                'stock' => 4,
                'barcode' => '9782070360024',
                'image' => UploadedFile::fake()->image('livre.jpg'),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('9782070360024', Product::firstWhere('slug', 'livre-de-cuisine')->defaultVariant->barcode);
    }

    private function order(int $quantity): Order
    {
        $commune = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1500, 'is_active' => true])->communes()->create(['name' => 'Cocody']);
        $cart = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDay()]);
        $cart->items()->create(['product_variant_id' => $this->product->defaultVariant->id, 'quantity' => $quantity]);

        return app(PlaceOrder::class)->handle($cart, [
            'customer_name' => 'Koffi Yao', 'phone' => '+2250701020304', 'email' => null, 'commune_id' => $commune->id,
            'destination_city' => null, 'district' => 'Riviera', 'landmark' => null, 'note' => null,
            'payment_method' => PaymentMethod::CashOnDelivery->value, 'marketing_opt_in' => false,
        ]);
    }
}
