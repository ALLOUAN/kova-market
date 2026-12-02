<?php

namespace Tests\Feature;

use App\Models\BundleOffer;
use App\Models\Cart;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Cart\CartManager;
use Database\Seeders\DemoBuyNowScenariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The demo of « Acheter maintenant »: one product per case, each leading where it should.
 */
class DemoBuyNowScenariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_makes_one_product_per_case_and_can_run_again(): void
    {
        $this->seed(DemoBuyNowScenariosSeeder::class);
        $this->seed(DemoBuyNowScenariosSeeder::class);

        foreach (array_keys(DemoBuyNowScenariosSeeder::EXPECTED) as $slug) {
            $this->assertSame(1, Product::where('slug', $slug)->count(), $slug);
        }
        $this->assertSame(3, Product::where('slug', 'demo-achat-t-shirt-tailles')->sole()->variants()->count());
        $this->assertSame(2, Product::where('slug', 'demo-achat-pack-duo')->sole()->bundleItems()->count());
        $this->assertSame(1, QuantityOffer::where('name', 'Démo : 2 ou 3 achetés')->count());
        $this->assertSame(2, BundleOffer::where('name', 'Démo : casque + étui')->sole()->items()->count());
        $this->assertNotNull(Product::where('slug', 'demo-achat-en-promotion')->sole()->defaultVariant->currentComparePrice());
    }

    public function test_each_demo_product_goes_where_it_should_with_buy_now(): void
    {
        $this->seed(DemoBuyNowScenariosSeeder::class);
        $listing = $this->get('/categorie/'.DemoBuyNowScenariosSeeder::CATEGORY)->assertOk();

        foreach (DemoBuyNowScenariosSeeder::EXPECTED as $slug => $destination) {
            // A new visitor for each product: an empty cart.
            $this->flushSession();
            $this->app->forgetScopedInstances();
            $product = Product::where('slug', $slug)->sole();

            // The card's « Acheter »: the order form at once, or the product page to choose first.
            $destination === 'commande'
                ? $listing->assertSee('name="buy_now" value="1" aria-label="Acheter « '.e($product->name).' »"', false)
                : $listing->assertSee('href="'.$product->url().'" aria-label="Acheter « '.e($product->name).' »', false);

            // From the product page, « Acheter maintenant »: always the order form, without the cart page.
            $this->post('/panier/articles', ['variant_id' => $product->defaultVariant->id, 'buy_now' => 1])->assertRedirect('/commande');
            Cart::query()->delete();
            $this->withCookie(CartManager::COOKIE, '');
        }
    }
}
