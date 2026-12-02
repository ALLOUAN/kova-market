<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Cart\CartManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The quick purchase of one product: « Acheter maintenant » on the product page goes straight to the order form with
 * this product alone (the offer or formula chosen), whatever is already in the cart; the cart stays for « Ajouter au
 * panier » (several products) and the customer's account, and nothing in it is lost.
 */
class ExpressPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Product $inCart;

    private Product $bought;

    protected function setUp(): void
    {
        parent::setUp();

        $this->inCart = Product::factory()->create(['name' => 'Chargeur rapide', 'price' => 5000, 'stock' => 10]);
        $this->bought = Product::factory()->create(['name' => 'Gummies vinaigre de cidre', 'price' => 10000, 'stock' => 10]);
        // An offer to choose on the product page: it used to send the visitor through the cart.
        QuantityOffer::factory()->create()->products()->attach($this->bought);
    }

    public function test_buy_now_orders_this_product_alone_and_leaves_the_cart_as_it_was(): void
    {
        $this->addToCart($this->inCart);

        $this->post('/panier/articles', ['variant_id' => $this->bought->defaultVariant->id, 'quantity' => 2, 'buy_now' => 1])
            ->assertRedirect('/commande');

        // The order form: the product bought, not the cart's charger.
        $this->get('/commande')->assertOk()->assertSee('Gummies vinaigre de cidre')->assertDontSee('Chargeur rapide');

        $commune = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1000, 'delay_label' => 'J+1', 'is_active' => true])->communes()->create(['name' => 'Cocody']);
        $this->post('/commande', [
            'customer_name' => 'Awa Koné', 'phone' => '0701020304', 'commune_id' => $commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ])->assertRedirect();

        $order = Order::sole();
        $this->assertSame(['Gummies vinaigre de cidre'], $order->items->pluck('product_name')->all());
        $this->assertSame(2, $order->items->sole()->quantity);

        // Back in the store: the cart still holds the charger, and only it.
        $this->get('/panier')->assertOk()->assertSee('Chargeur rapide')->assertDontSee('Gummies vinaigre de cidre');
        $this->assertSame(1, Cart::count());
    }

    public function test_leaving_the_order_form_puts_the_product_in_the_cart_with_the_rest(): void
    {
        $this->addToCart($this->inCart);
        $this->post('/panier/articles', ['variant_id' => $this->bought->defaultVariant->id, 'buy_now' => 1]);
        $this->get('/commande')->assertOk();

        // The order form's own background requests keep the express purchase.
        $this->get(route('checkout.summary'))->assertOk()->assertSee('Gummies vinaigre de cidre')->assertDontSee('Chargeur rapide');
        $this->postJson(route('cart.contact'), ['customer_name' => 'Awa', 'phone' => '0701020304'])->assertOk();
        $this->assertTrue(session()->has(CartManager::EXPRESS));

        // Another page of the store: the product joins the cart, nothing lost.
        $this->get('/boutique')->assertOk();
        $this->assertFalse(session()->has(CartManager::EXPRESS));
        $this->get('/panier')->assertSee('Chargeur rapide')->assertSee('Gummies vinaigre de cidre');
        $cart = Cart::sole();
        $this->assertSame(2, $cart->items()->count());
        // The contact typed on the order form stays for the abandoned-cart reminder.
        $this->assertSame('+2250701020304', $cart->contact_phone);
    }

    public function test_an_order_form_left_open_elsewhere_is_never_shown_stale(): void
    {
        $this->post('/panier/articles', ['variant_id' => $this->bought->defaultVariant->id, 'buy_now' => 1]);

        // Not kept by the browser (back button): always the order as it stands.
        $this->assertStringContainsString('no-store', $this->get('/commande')->headers->get('Cache-Control'));
        $line = Cart::sole()->items()->sole()->public_id;

        // Another page opened meanwhile: the product went back to the cart, its line too. The old order form's − / +
        // get a 404, on which the page reloads itself (pages.checkout) instead of seeming to do nothing.
        $this->get('/boutique');
        $this->patchJson("/panier/articles/{$line}", ['quantity' => 2])->assertNotFound();
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->get('/commande')->assertOk()->assertSee('Gummies vinaigre de cidre');
    }

    public function test_adding_to_the_cart_during_a_quick_purchase_keeps_both_products_in_the_cart(): void
    {
        $this->post('/panier/articles', ['variant_id' => $this->bought->defaultVariant->id, 'buy_now' => 1]);
        $this->addToCart($this->inCart);

        $this->assertFalse(session()->has(CartManager::EXPRESS));
        $this->assertSame(1, Cart::count());
        $this->assertSame(2, Cart::sole()->items()->count());
    }

    private function addToCart(Product $product): void
    {
        $this->post('/panier/articles', ['variant_id' => $product->defaultVariant->id])->assertRedirect();
        $this->withCookie(CartManager::COOKIE, Cart::query()->oldest('id')->first()->token);
    }
}
