<?php

namespace Tests\Feature;

use App\Enums\CouponType;
use App\Models\BundleOffer;
use App\Models\Cart;
use App\Models\Commune;
use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Cart\CartManager;
use App\Services\Cart\CartSummary;
use App\Services\Orders\OrderReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order scenarios worked out by hand, checked at every step: the product page's offer, the cart, the order form, the
 * order recorded and its receipt must all say the same amounts — prices, quantity offers, bundles, promo codes,
 * delivery paid or free, total to pay.
 */
class PricingScenariosTest extends TestCase
{
    use RefreshDatabase;

    private Commune $commune;

    protected function setUp(): void
    {
        parent::setUp();

        $zone = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1500, 'is_active' => true]);
        $this->commune = $zone->communes()->create(['name' => 'Cocody']);
    }

    public function test_quantity_offer_in_amounts_from_the_product_page_to_the_receipt(): void
    {
        // 10 000 FCFA; 2 articles: −2 000 on each; 3 articles: −3 000 on each.
        $product = $this->product(10000);
        $this->offer($product, [[2, QuantityOffer::AMOUNT, 2000], [3, QuantityOffer::AMOUNT, 3000]]);

        // Product page: 2 → 16 000 (instead of 20 000), 3 → 21 000 (instead of 30 000).
        $this->get($product->url())->assertOk()
            ->assertSeeText($this->fcfa(16000))->assertSeeText($this->fcfa(20000))
            ->assertSeeText($this->fcfa(21000))->assertSeeText($this->fcfa(30000));

        // 3 articles at 7 000 = 21 000 + 1 500 delivery = 22 500.
        $this->add($product, 3);
        $this->assertSteps(subtotal: 21000, discount: 0, fee: 1500, total: 22500);
        $this->assertSame([7000, 21000], [Order::sole()->items->sole()->unit_price, Order::sole()->items->sole()->line_total]);
    }

    public function test_quantity_offer_with_a_discount_on_the_total_counts_it_once(): void
    {
        // 10 000 FCFA; 2 articles: −2 000 on the total; 3 articles: −3 000 on the total.
        $product = $this->product(10000);
        $this->offer($product, [[2, QuantityOffer::AMOUNT_TOTAL, 2000], [3, QuantityOffer::AMOUNT_TOTAL, 3000]]);

        // Product page: 1 → 10 000; 2 → 18 000 (instead of 20 000); 3 → 27 000 (instead of 30 000); never −2 000 × 2.
        $this->get($product->url())->assertOk()
            ->assertSeeText('Réduction totale : −'.$this->fcfa(2000))->assertSeeText('Réduction totale : −'.$this->fcfa(3000))
            ->assertSeeText($this->fcfa(18000))->assertSeeText($this->fcfa(20000))
            ->assertSeeText($this->fcfa(27000))->assertSeeText($this->fcfa(30000))
            ->assertDontSeeText($this->fcfa(16000))->assertDontSeeText($this->fcfa(21000))
            ->assertDontSeeText('sur chaque article');

        // Cart: 1 article, then 2, then 3 — the tier follows the quantity.
        $this->add($product, 1);
        $line = fn () => Cart::sole()->items()->sole();
        $this->assertSame(10000, $this->summary()->subtotal);
        $this->patch(route('cart.items.update', $line()), ['quantity' => 2]);
        $this->assertSame(18000, $this->summary()->subtotal);
        $this->get('/panier')->assertSeeText('Réduction totale : −'.$this->fcfa(2000).' (offre dès 2)');
        $this->patch(route('cart.items.update', $line()), ['quantity' => 3]);
        $this->assertSame(27000, $this->summary()->subtotal);

        // Back to 2, then 3 again: no discount kept from the higher tier.
        $this->patch(route('cart.items.update', $line()), ['quantity' => 2]);
        $this->assertSame(18000, $this->summary()->subtotal);
        $this->patch(route('cart.items.update', $line()), ['quantity' => 3]);

        // Back on the product page: the same prices.
        $this->get($product->url())->assertSeeText($this->fcfa(27000));

        // 27 000 + 1 500 delivery = 28 500, the order line at 27 000 (9 000 each).
        $this->assertSteps(subtotal: 27000, discount: 0, fee: 1500, total: 28500);
        $this->assertSame([9000, 27000], [Order::sole()->items->sole()->unit_price, Order::sole()->items->sole()->line_total]);
    }

    public function test_a_discount_on_the_total_beyond_its_tier_and_on_any_price(): void
    {
        // 7 000 FCFA, −2 000 on the total from 3: 3 → 19 000 (6 333 each, shown rounded), 4 → 26 000 (the best tier
        // reached, once); removing the line empties the cart.
        $product = $this->product(7000);
        $this->offer($product, [[3, QuantityOffer::AMOUNT_TOTAL, 2000]]);

        $this->add($product, 4);
        $this->assertSame(26000, $this->summary()->subtotal);
        $this->patch(route('cart.items.update', Cart::sole()->items()->sole()), ['quantity' => 3]);
        $this->assertSteps(subtotal: 19000, discount: 0, fee: 1500, total: 20500);
        $this->assertSame([6333, 19000], [Order::sole()->items->sole()->unit_price, Order::sole()->items->sole()->line_total]);
    }

    public function test_the_crossed_out_amounts_of_an_offer_follow_the_prix_barre_of_the_product(): void
    {
        // Sold 10 000 instead of 12 000 ("Prix barré"); −2 000 / −3 000 on the total from 2 / 3.
        $product = $this->product(10000);
        $product->defaultVariant->update(['compare_at_price' => 12000]);
        $this->offer($product, [[2, QuantityOffer::AMOUNT_TOTAL, 2000], [3, QuantityOffer::AMOUNT_TOTAL, 3000]]);

        // Crossed out: 12 000 × quantity; paid: the selling price, the offer taken off the total.
        $this->get($product->url())->assertOk()
            ->assertSee('<del data-offer-regular >'.$this->fcfa(12000).'</del>', false)
            ->assertSeeText($this->fcfa(24000))->assertSeeText($this->fcfa(18000))
            ->assertSeeText($this->fcfa(36000))->assertSeeText($this->fcfa(27000));

        $this->add($product, 3);
        $this->assertSteps(subtotal: 27000, discount: 0, fee: 1500, total: 28500);
    }

    public function test_a_line_removed_and_no_offer_at_all(): void
    {
        $offered = $this->product(10000);
        $this->offer($offered, [[2, QuantityOffer::AMOUNT_TOTAL, 2000]]);
        $plain = $this->product(4000);

        $this->add($offered, 2);
        $this->add($plain, 3);
        $this->assertSame(18000 + 12000, $this->summary()->subtotal);

        // The offered line removed: the plain one at its normal price.
        $this->delete(route('cart.items.destroy', Cart::sole()->items()->where('product_variant_id', $offered->defaultVariant->id)->sole()));
        $this->assertSteps(subtotal: 12000, discount: 0, fee: 1500, total: 13500);
    }

    public function test_quantity_offer_with_a_percentage_code_counts_the_code_on_the_offer_price(): void
    {
        // 2 × (10 000 − 2 000) = 16 000; code −10 % → −1 600 (not −2 000 on the full price); + 1 500 = 15 900.
        $product = $this->product(10000);
        $this->offer($product, [[2, QuantityOffer::AMOUNT, 2000]]);
        $this->add($product, 2);
        $this->code(CouponType::Percentage, 10);

        $this->assertSteps(subtotal: 16000, discount: 1600, fee: 1500, total: 15900);
    }

    public function test_percentage_tier_and_amount_code(): void
    {
        // 7 500 FCFA, −10 % from 2: 6 750 each → 13 500; code −1 000; + 1 500 = 14 000.
        $product = $this->product(7500);
        $this->offer($product, [[2, QuantityOffer::PERCENT, 10]]);
        $this->add($product, 2);
        $this->code(CouponType::Fixed, 1000);

        $this->assertSteps(subtotal: 13500, discount: 1000, fee: 1500, total: 14000);
    }

    public function test_bundle_with_a_percentage_code(): void
    {
        // 2 coffees (10 000) + 1 mug (20 000) = 40 000, bundle −25 % = 30 000; code −10 % → −3 000; + 1 500 = 28 500.
        $coffee = $this->product(10000);
        $mug = $this->product(20000);
        $bundle = BundleOffer::factory()->withProducts([[$coffee, 2], [$mug, 1]])->create();
        $this->post('/panier/articles', ['bundle_offer_id' => $bundle->id]);
        $this->keepCart();
        $this->code(CouponType::Percentage, 10);

        $this->assertSteps(subtotal: 30000, discount: 3000, fee: 1500, total: 28500);
        $this->assertSame(30000, (int) Order::sole()->items->sum('line_total'));
    }

    public function test_free_delivery_threshold_counts_the_offer_price(): void
    {
        $zone = $this->commune->zone;
        $zone->update(['free_shipping_threshold' => 20000]);
        $product = $this->product(10000);
        $this->offer($product, [[2, QuantityOffer::AMOUNT, 2000], [3, QuantityOffer::AMOUNT, 3000]]);

        // 2 articles: 16 000 < 20 000 → delivery to pay.
        $this->add($product, 2);
        $this->post('/panier/commune', ['commune_id' => $this->commune->id]);
        $summary = $this->summary();
        $this->assertSame([16000, 1500, 17500], [$summary->subtotal, $summary->shippingFee, $summary->total()]);

        // 3 articles: 21 000 ≥ 20 000 → delivery free, nothing added.
        $this->patch(route('cart.items.update', Cart::sole()->items()->sole()), ['quantity' => 3]);
        $this->assertSteps(subtotal: 21000, discount: 0, fee: 0, total: 21000);
    }

    public function test_free_delivery_code_with_an_offer(): void
    {
        // 2 × 8 000 = 16 000; free-delivery code: no fee, no discount on the goods.
        $product = $this->product(10000);
        $this->offer($product, [[2, QuantityOffer::AMOUNT, 2000]]);
        $this->add($product, 2);
        $this->code(CouponType::FreeShipping, 0);

        $this->assertSteps(subtotal: 16000, discount: 0, fee: 0, total: 16000);
    }

    public function test_free_delivery_product_with_an_offer(): void
    {
        $product = $this->product(10000, freeShipping: true);
        $this->offer($product, [[2, QuantityOffer::PERCENT, 10]]);
        $this->add($product, 2);

        $this->assertSteps(subtotal: 18000, discount: 0, fee: 0, total: 18000);
    }

    /**
     * Cart page, order form and order (with its receipt) owe the same amounts.
     */
    private function assertSteps(int $subtotal, int $discount, int $fee, int $total): void
    {
        $this->post('/panier/commune', ['commune_id' => $this->commune->id]);

        // Cart.
        $summary = $this->summary();
        $this->assertSame([$subtotal, $discount, $fee, $total], [$summary->subtotal, $summary->discount, $summary->shippingFee, $summary->total()], 'Panier');
        $this->get('/panier')->assertOk()->assertSeeText($this->fcfa($total));

        // Order form: the amounts its script adds the commune's fee to.
        $this->get('/commande')->assertOk()
            ->assertSee('data-subtotal="'.$subtotal.'"', false)
            ->assertSee('data-discount="'.$discount.'"', false)
            ->assertSee('data-free-delivery="'.($fee === 0 && $summary->deliveryIsFree() && ($summary->productsShipFree || $summary->hasFreeShippingCoupon()) ? '1' : '0').'"', false);

        // The order recorded, and its receipt.
        $this->post('/commande', [
            'customer_name' => 'Awa Koné', 'phone' => '0701020304', 'email' => null, 'commune_id' => $this->commune->id,
            'district' => 'Riviera', 'landmark' => null, 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ])->assertRedirect();
        $order = Order::sole();
        $this->assertSame([$subtotal, $discount, $fee, $total], [$order->subtotal, $order->discount, $order->shipping_fee, $order->total], 'Commande');
        $this->assertSame($subtotal, (int) $order->items->sum('line_total'), 'Lignes de la commande');
        $this->assertStringContainsString($this->fcfa($total), app(OrderReceipt::class)->html($order));
    }

    private function product(int $price, bool $freeShipping = false): Product
    {
        return Product::factory()->create(['price' => $price, 'stock' => 50, 'free_shipping' => $freeShipping]);
    }

    /**
     * @param  list<array{0: int, 1: string, 2: int}>  $tiers  quantity, type, value
     */
    private function offer(Product $product, array $tiers): void
    {
        QuantityOffer::factory()->create([
            'tiers' => array_map(fn (array $tier) => ['quantity' => $tier[0], 'type' => $tier[1], 'value' => $tier[2], 'badge' => null], $tiers),
        ])->products()->attach($product);
        $this->app->forgetScopedInstances();
    }

    private function add(Product $product, int $quantity): void
    {
        $this->post('/panier/articles', ['variant_id' => $product->defaultVariant->id, 'quantity' => $quantity]);
        $this->keepCart();
    }

    private function keepCart(): void
    {
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->app->forgetScopedInstances();
    }

    private function code(CouponType $type, int $value): void
    {
        $coupon = Coupon::factory()->create(['type' => $type, 'value' => $value]);
        $this->post('/panier/code-promo', ['code' => $coupon->code])->assertSessionMissing('coupon_error');
    }

    private function summary(): CartSummary
    {
        $this->app->forgetScopedInstances();
        $this->get('/panier');

        return app(CartManager::class)->summary();
    }

    private function fcfa(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{00A0}")."\u{00A0}FCFA";
    }
}
