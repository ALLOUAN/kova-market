<?php

namespace Tests\Feature;

use App\Models\BundleOffer;
use App\Models\Cart;
use App\Models\Commune;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Catalog\StockManager;
use Database\Seeders\DeliverySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CartTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_adds_a_product_and_finds_it_again_through_the_cookie(): void
    {
        $product = Product::factory()->create(['name' => 'Enceinte JBL', 'price' => 45000, 'stock' => 10]);

        $this->addToCart(['variant_id' => $product->defaultVariant->id, 'quantity' => 2])
            ->assertSessionHas('cart_status', '« Enceinte JBL » a été ajouté au panier (2 au total).')
            ->assertCookie(CartManager::COOKIE);

        $this->get('/panier')->assertOk()->assertSeeText('Enceinte JBL')->assertSeeText("90\u{00A0}000\u{00A0}FCFA");
        $this->assertSame(1, Cart::count());
    }

    public function test_removing_an_article_stays_on_the_cart_until_the_last_one_which_leads_home_with_a_window(): void
    {
        [$a, $b, $c] = Product::factory()->count(3)->create(['stock' => 10])->all();
        foreach ([$a, $b, $c] as $product) {
            $this->addToCart(['variant_id' => $product->defaultVariant->id, 'quantity' => 1]);
        }
        $line = fn (Product $product) => Cart::sole()->items()->where('product_variant_id', $product->defaultVariant->id)->sole()->public_id;

        // Test 1: 3 products, one removed: still on the cart, 2 left, totals worked out again.
        $this->delete(route('cart.items.destroy', $line($a)))->assertRedirect('/panier')->assertSessionMissing('cart_emptied')->assertSessionMissing('cart_status');
        $this->assertSame(2, Cart::sole()->items()->count());
        $this->get('/panier')->assertOk()->assertDontSeeText($a->name)->assertSeeText($b->name)->assertSeeText($c->name);

        // Test 2: 2 products, the first removed (here by setting its quantity to 0): still on the cart, 1 left.
        $this->patch(route('cart.items.update', $line($b)), ['quantity' => 0])->assertRedirect('/panier');
        $this->assertSame(1, Cart::sole()->items()->count());

        // Test 3: the last one removed: home page, with the "Votre panier est vide !" window, once.
        $this->delete(route('cart.items.destroy', $line($c)))->assertRedirect('/')->assertSessionHas('cart_emptied')->assertSessionMissing('cart_status');
        $this->assertSame(0, Cart::sole()->items()->count());
        $this->get('/')->assertOk()
            ->assertSee('kovaCartEmptiedModal', false)
            ->assertSeeText('Votre panier est vide !')
            ->assertSeeText('Continuer mes achats')
            ->assertSee('href="'.route('shop.index').'"', false);

        // Test 5: a reload neither shows the window again nor brings an article back.
        $this->get('/')->assertOk()->assertDontSee('kovaCartEmptiedModal', false);
        $this->get('/panier')->assertOk()->assertDontSeeText($c->name);

        // Test 4: the cart works as before afterwards.
        $this->addToCart(['variant_id' => $a->defaultVariant->id, 'quantity' => 2])->assertSessionHas('cart_status');
        $this->assertSame(2, Cart::sole()->items()->sole()->quantity);
        $this->get('/panier')->assertOk()->assertSeeText($a->name);
    }

    public function test_a_signed_in_customer_emptying_the_cart_also_goes_home(): void
    {
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['stock' => 10]);
        $this->post('/panier/articles', ['variant_id' => $product->defaultVariant->id, 'quantity' => 1]);

        $this->delete(route('cart.items.destroy', Cart::sole()->items()->sole()->public_id))->assertRedirect('/')->assertSessionHas('cart_emptied');
        $this->assertSame(0, Cart::sole()->items()->count());
    }

    public function test_quantities_are_capped_to_the_stock(): void
    {
        $variant = Product::factory()->create(['stock' => 3])->defaultVariant;

        $this->addToCart(['variant_id' => $variant->id, 'quantity' => 2]);
        $this->addToCart(['variant_id' => $variant->id, 'quantity' => 5])
            ->assertSessionHas('cart_status', fn (string $message) => str_contains($message, '(3 au total)'));

        $item = Cart::sole()->items()->sole();
        $this->patch("/panier/articles/{$item->public_id}", ['quantity' => 9])->assertSessionHas('cart_status', 'Quantité ramenée à 3 : c’est le stock disponible.');
        $this->assertSame(3, $item->fresh()->quantity);
        // A quantity changed as asked: no message (no window after every + or −).
        $this->patch("/panier/articles/{$item->public_id}", ['quantity' => 2])->assertRedirect('/panier')->assertSessionMissing('cart_status');
        $this->assertSame(2, $item->fresh()->quantity);
    }

    public function test_sold_out_or_retired_products_cannot_be_added(): void
    {
        $soldOut = Product::factory()->create(['stock' => 0]);
        $retired = Product::factory()->create(['is_active' => false]);

        $this->addToCart(['product_id' => $soldOut->id])->assertSessionHas('cart_error', 'Ce produit est épuisé.');
        $this->addToCart(['product_id' => $retired->id])->assertSessionHas('cart_error', 'Ce produit n’est plus en vente.');
        $this->assertSame(0, Cart::count());
    }

    public function test_a_line_that_became_unavailable_is_flagged_and_left_out_of_the_total(): void
    {
        $kept = Product::factory()->create(['name' => 'Casque', 'price' => 20000, 'stock' => 5]);
        $gone = Product::factory()->create(['name' => 'Montre', 'price' => 80000, 'stock' => 5]);
        $this->addToCart(['product_id' => $kept->id]);
        $this->addToCart(['product_id' => $gone->id]);

        $gone->update(['is_active' => false]);

        $this->get('/panier')
            ->assertSeeText('Ce produit n’est plus en vente : il ne sera pas commandé.')
            ->assertSeeText('Sous-total (1 article)')
            ->assertSeeText("20\u{00A0}000\u{00A0}FCFA");
    }

    public function test_the_price_shown_is_always_the_current_price(): void
    {
        $product = Product::factory()->create(['price' => 57300]);
        $this->addToCart(['product_id' => $product->id]);

        $product->defaultVariant->update(['price' => 42700]);

        $this->get('/panier')->assertSeeText("42\u{00A0}700\u{00A0}FCFA")->assertDontSeeText("57\u{00A0}300\u{00A0}FCFA");
    }

    public function test_a_line_of_another_cart_cannot_be_changed(): void
    {
        $other = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDay()]);
        $item = $other->items()->create(['product_variant_id' => Product::factory()->create()->defaultVariant->id, 'quantity' => 1]);

        $this->patch("/panier/articles/{$item->public_id}", ['quantity' => 3])->assertNotFound();
        $this->delete("/panier/articles/{$item->public_id}")->assertNotFound();
        $this->assertSame(1, $item->fresh()->quantity);
    }

    public function test_the_commune_gives_the_delivery_fee_and_free_delivery_applies_above_the_threshold(): void
    {
        $zone = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1500, 'delay_label' => 'J+1', 'is_active' => true]);
        $cocody = $zone->communes()->create(['name' => 'Cocody']);
        Setting::store(['delivery.free_shipping_threshold' => 100000]);
        $product = Product::factory()->create(['price' => 60000, 'stock' => 5]);
        $this->addToCart(['product_id' => $product->id]);

        $this->get('/panier')->assertSeeText('Choisissez votre commune')->assertSeeText("Plus que 40\u{00A0}000\u{00A0}FCFA");

        $this->post('/panier/commune', ['commune_id' => $cocody->id])->assertRedirect('/panier');
        $this->get('/panier')->assertSeeText('Délai indicatif : J+1')->assertSeeText("61\u{00A0}500\u{00A0}FCFA");

        $this->addToCart(['product_id' => $product->id]);
        $this->get('/panier')->assertSeeText('Livraison gratuite')->assertSeeText("120\u{00A0}000\u{00A0}FCFA");
    }

    public function test_communes_of_closed_or_unpriced_zones_are_not_offered(): void
    {
        $this->seed(DeliverySeeder::class);
        $this->addToCart(['product_id' => Product::factory()->create()->id]);

        $this->get('/panier')->assertSeeText('Les zones de livraison seront bientôt disponibles.')->assertDontSee('<option value="'.Commune::first()->id.'"', false);
        $this->post('/panier/commune', ['commune_id' => Commune::first()->id])->assertSessionHas('cart_error', 'La livraison n’est pas disponible pour cette commune.');
    }

    public function test_the_guest_cart_joins_the_account_at_sign_in(): void
    {
        $user = User::factory()->customer()->create(['phone' => '0701020304']);
        $variant = Product::factory()->create(['stock' => 10])->defaultVariant;
        $owned = Cart::create(['token' => fake()->uuid(), 'user_id' => $user->id, 'expires_at' => now()->addDay()]);
        $owned->items()->create(['product_variant_id' => $variant->id, 'quantity' => 2]);
        $other = Product::factory()->create(['name' => 'Chargeur'])->defaultVariant;

        $this->addToCart(['variant_id' => $variant->id, 'quantity' => 3]);
        $this->addToCart(['variant_id' => $other->id]);
        $this->post('/login', ['login' => '0701020304', 'password' => 'password']);

        $this->assertSame(1, Cart::count());
        $this->assertSame([5, 1], [$owned->items()->where('product_variant_id', $variant->id)->value('quantity'), $owned->items()->where('product_variant_id', $other->id)->value('quantity')]);
        $this->get('/panier')->assertSeeText('Chargeur');
    }

    public function test_buy_now_from_the_product_page_goes_straight_to_the_order_form_whatever_was_chosen(): void
    {
        // A quantity offer ("Offre famille"), chosen on the product page: the order form shows it again.
        $tiered = Product::factory()->create(['stock' => 20]);
        QuantityOffer::factory()->create()->products()->attach($tiered);
        $this->addToCart(['variant_id' => $tiered->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande')->assertSessionMissing('cart_status');
        $this->app->forgetScopedInstances();

        // In a bundle, bought alone or as the bundle: the order form.
        [$coffee, $mug, $plain] = Product::factory()->count(3)->create(['stock' => 20])->all();
        $bundle = BundleOffer::factory()->withProducts([[$coffee, 1], [$mug, 1]])->create();
        $this->addToCart(['variant_id' => $coffee->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');
        $this->addToCart(['bundle_offer_id' => $bundle->id, 'buy_now' => 1])->assertRedirect('/commande');
        $this->app->forgetScopedInstances();

        // A single price, no offer: straight to the order form.
        $this->addToCart(['variant_id' => $plain->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');

        // A promotion running (crossed-out price): the order form.
        $onSale = Product::factory()->create(['price' => 8000, 'stock' => 20]);
        $onSale->defaultVariant->update(['compare_at_price' => 10000]);
        $this->addToCart(['variant_id' => $onSale->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');

        // Variants (size, colour…): the order form, with the one chosen.
        $sized = Product::factory()->create(['stock' => 20]);
        app(StockManager::class)->createVariant($sized, ['sku' => 'TAILLE-L', 'price' => 5000], 10);
        $this->addToCart(['variant_id' => $sized->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');

        // A pack (several products sold as one): the order form.
        $pack = Product::factory()->create(['stock' => 20, 'is_bundle' => true]);
        $this->addToCart(['variant_id' => $pack->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');

        // The cards' "Acheter": the order form for the plain product only, the product page for the others.
        $this->app->forgetScopedInstances();
        $this->get('/boutique')->assertOk()
            ->assertSee('name="buy_now" value="1" aria-label="Acheter « '.$plain->name.' »"', false)
            ->assertSee('href="'.$tiered->url().'" aria-label="Acheter « '.$tiered->name.' » (voir l’offre)"', false)
            ->assertSee('href="'.$onSale->url().'" aria-label="Acheter « '.$onSale->name.' » (voir l’offre)"', false)
            ->assertSee('href="'.$sized->url().'" aria-label="Acheter « '.$sized->name.' » (choisir une option)"', false);

        // The order form asks for the WhatsApp number, where the confirmation is sent.
        $this->get('/commande')->assertOk()->assertSeeText('Entrez votre numéro WhatsApp')->assertSeeText('envoyés sur WhatsApp')->assertDontSeeText('Téléphone*');
    }

    public function test_the_option_of_a_line_is_chosen_in_the_cart(): void
    {
        $shirt = Product::factory()->create(['name' => 'T-shirt', 'price' => 7000, 'stock' => 10]);
        $large = app(StockManager::class)->createVariant($shirt, ['sku' => 'TSHIRT-L', 'price' => 8000], 2);
        $this->addToCart(['variant_id' => $shirt->defaultVariant->id, 'quantity' => 3]);
        $line = fn () => Cart::sole()->items()->sole();

        // Another option: the line follows it, capped to its stock, and says so.
        $this->patch(route('cart.items.variant', $line()), ['variant_id' => $large->id])
            ->assertRedirect('/panier')->assertSessionHas('cart_status', 'Quantité ramenée à 2 : c’est le stock disponible pour cette option.');
        $this->assertSame([$large->id, 2], [$line()->product_variant_id, $line()->quantity]);
        $this->get('/panier')->assertSeeText("16\u{00A0}000\u{00A0}FCFA");

        // Back to an option already in the cart: one line, the quantities joined.
        $this->addToCart(['variant_id' => $shirt->defaultVariant->id, 'quantity' => 1]);
        $small = Cart::sole()->items()->where('product_variant_id', $shirt->defaultVariant->id)->sole();
        $this->patch(route('cart.items.variant', $small), ['variant_id' => $large->id])->assertRedirect('/panier');
        $this->assertSame(1, Cart::sole()->items()->count());
        $this->assertSame(2, $line()->quantity);

        // Another product's variant, or a sold-out option: refused.
        $other = Product::factory()->create(['stock' => 5]);
        $this->patch(route('cart.items.variant', $line()), ['variant_id' => $other->defaultVariant->id])->assertSessionHasErrors('variant_id');
        $shirt->defaultVariant->forceFill(['stock' => 0])->save();
        $this->patch(route('cart.items.variant', $line()), ['variant_id' => $shirt->defaultVariant->id])->assertSessionHas('cart_error', 'Cette option est épuisée.');
        $this->assertSame($large->id, $line()->product_variant_id);
    }

    public function test_the_order_form_changes_quantities_in_place(): void
    {
        $watch = Product::factory()->create(['name' => 'Montre connectée', 'price' => 7000, 'stock' => 3]);
        $mug = Product::factory()->create(['name' => 'Tasse', 'price' => 2000, 'stock' => 10]);
        $this->addToCart(['variant_id' => $watch->defaultVariant->id, 'quantity' => 1]);
        $this->addToCart(['variant_id' => $mug->defaultVariant->id, 'quantity' => 1]);
        $line = fn (Product $product) => Cart::sole()->items()->where('product_variant_id', $product->defaultVariant->id)->sole();

        // − / + and the bin on every article of "Votre commande".
        $this->get('/commande')->assertOk()
            ->assertSee('data-checkout-qty="'.route('cart.items.update', $line($watch)).'"', false)
            ->assertSee('data-checkout-remove="'.route('cart.items.destroy', $line($mug)).'"', false)
            ->assertSee('data-subtotal="9000"', false);

        // +: an answer, not a page; the summary drawn again with the new amounts.
        // (JSON requests carry the cart cookie, as the page's fetch does.)
        $this->withCredentials();
        $this->patchJson(route('cart.items.update', $line($watch)), ['quantity' => 2])->assertOk()->assertExactJson(['quantity' => 2, 'message' => null]);
        $this->get(route('checkout.summary'))->assertOk()->assertSee('data-subtotal="16000"', false)->assertSeeText("16\u{00A0}000\u{00A0}FCFA");

        // Beyond the stock: kept at the stock, and said; + then greyed.
        $this->patchJson(route('cart.items.update', $line($watch)), ['quantity' => 9])->assertOk()->assertJson(['quantity' => 3, 'message' => 'Quantité ramenée à 3 : c’est le stock disponible.']);
        $this->get(route('checkout.summary'))->assertSee('data-quantity="4" aria-label="Ajouter un Montre connectée" disabled', false);

        // The bin: the line goes; the last one empties the cart and the page goes home, with its window.
        $this->deleteJson(route('cart.items.destroy', $line($mug)))->assertOk()->assertExactJson(['removed' => true]);
        $this->deleteJson(route('cart.items.destroy', $line($watch)))->assertOk()->assertExactJson(['redirect' => route('home')]);
        $this->get('/')->assertSee('kovaCartEmptiedModal', false);
    }

    public function test_buy_now_goes_to_the_order_form_and_variants_with_options_are_chosen_in_the_quick_view(): void
    {
        $simple = Product::factory()->create();
        $withOptions = Product::factory()->create();
        app(StockManager::class)->createVariant($withOptions, ['sku' => 'OPTION-2', 'price' => 1000], 1);

        $this->addToCart(['variant_id' => $simple->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande')->assertSessionMissing('cart_status');

        // Every card has an add-to-cart button; with several options it opens the quick view to choose one.
        $this->get('/boutique')->assertDontSeeText('Choisir une option')
            ->assertSee('data-quick-view-url="'.route('products.quick-view', $withOptions).'" data-product-url="'.$withOptions->url().'" aria-label="Ajouter « '.$withOptions->name.' » au panier (choisir une option)"', false)
            // …and "Acheter": a plain product straight to the order form (buy_now with the card's form); options → the
            // product page, to choose one.
            ->assertSee('name="buy_now" value="1" aria-label="Acheter « '.$simple->name.' »"', false)
            ->assertSee('href="'.$withOptions->url().'" aria-label="Acheter « '.$withOptions->name.' » (choisir une option)"', false);

        // The card's "Acheter" sends what its form holds, as "Acheter maintenant": a single price → the order form.
        $this->addToCart(['product_id' => $simple->id, 'open' => 'sidenav', 'buy_now' => 1])->assertRedirect('/commande')->assertSessionMissing('cart_status');
        // From the product page, "Acheter maintenant" with options → the order form; left for the cart page, the product
        // joins the cart, where the option can still be changed.
        $this->addToCart(['product_id' => $withOptions->id, 'buy_now' => 1])->assertRedirect('/commande');
        $this->get('/panier')->assertSee('data-cart-option', false)->assertSee('OPTION-2', false);
        Cart::sole()->items()->delete();

        // The "+" adds the default variant in one click, options or not.
        $this->get('/boutique')->assertSee('class="kova-quick-add"', false);
        $this->addToCart(['product_id' => $withOptions->id])->assertSessionHas('cart_status');

        // Sent in the background from a card: the answer refreshes the header and the mini-cart, the page stays.
        $this->postJson('/panier/articles', ['product_id' => $simple->id])->assertOk()
            ->assertJsonStructure(['message', 'count', 'total', 'mini_cart']);
        $soldOut = Product::factory()->create(['stock' => 0]);
        $this->postJson('/panier/articles', ['product_id' => $soldOut->id])->assertUnprocessable()->assertJsonStructure(['message']);
    }

    public function test_expired_guest_carts_are_pruned_but_customer_carts_are_kept(): void
    {
        Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->subDay()]);
        Cart::create(['token' => fake()->uuid(), 'user_id' => User::factory()->create()->id, 'expires_at' => now()->subDay()]);

        $this->artisan('model:prune', ['--model' => [Cart::class]]);

        $this->assertSame(1, Cart::count());
        $this->assertNotNull(Cart::first()->user_id);
    }

    /**
     * Posts to the cart like a browser would: the guest cart cookie is sent back on the next requests.
     *
     * @param  array<string, mixed>  $data
     */
    private function addToCart(array $data): TestResponse
    {
        $response = $this->post('/panier/articles', $data);

        // The visitor's cart, as its cookie would hold it: never the express cart of « Acheter maintenant », kept in
        // the session.
        if ($cart = Cart::whereNull('user_id')->where('token', '!=', (string) session(CartManager::EXPRESS))->latest('id')->first()) {
            $this->withCookie(CartManager::COOKIE, $cart->token);
        }

        return $response;
    }

    public function test_the_header_shows_the_cart_count_and_total(): void
    {
        $product = Product::factory()->create(['price' => 30000, 'stock' => 5]);
        $this->addToCart(['product_id' => $product->id, 'quantity' => 2]);

        $this->get('/')->assertSee('<span class="access-box-count rbt-shiny" data-cart-count>2</span>', false)->assertSeeText("60\u{00A0}000\u{00A0}FCFA");
    }
}
