<?php

namespace Tests\Feature;

use App\Enums\BannerPlacement;
use App\Models\Banner;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Catalog\StockManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * The home banners' "Acheter maintenant" follow the cards' rule: a plain product (no offer, promotion or variant)
 * is bought at once, straight to the order form; any other opens its product page.
 */
class BannerBuyButtonTest extends TestCase
{
    use RefreshDatabase;

    private function bannerFor(Product $product, array $attributes = []): Banner
    {
        return Banner::create([
            'placement' => BannerPlacement::Hero, 'image' => 'assets/images/x.webp', 'title' => $product->name,
            'product_id' => $product->id, 'is_visible' => true, ...$attributes,
        ]);
    }

    public function test_a_banner_buys_a_plain_product_at_once_and_opens_the_page_of_the_others(): void
    {
        $plain = Product::factory()->create(['price' => 5000, 'stock' => 10]);

        $onSale = Product::factory()->create(['price' => 8000, 'stock' => 10]);
        $onSale->defaultVariant->update(['compare_at_price' => 10000]);

        $sized = Product::factory()->create(['stock' => 10]);
        app(StockManager::class)->createVariant($sized, ['sku' => 'BANNIERE-L', 'price' => 5000], 10);

        $tiered = Product::factory()->create(['stock' => 10]);
        QuantityOffer::factory()->create()->products()->attach($tiered);

        $pack = Product::factory()->create(['stock' => 10, 'is_bundle' => true]);
        $soldOut = Product::factory()->create(['stock' => 0]);

        $this->assertSame($plain->id, $this->bannerFor($plain)->toStorefront()['buy_product_id']);
        foreach ([$onSale, $sized, $tiered, $pack, $soldOut] as $product) {
            $banner = $this->bannerFor($product)->toStorefront();
            $this->assertNull($banner['buy_product_id'], $product->name);
            $this->assertSame($product->url(), $banner['url']);
        }

        // A link typed on the banner stays its own, even for a plain product.
        $this->assertNull($this->bannerFor($plain, ['url' => '/boutique'])->toStorefront()['buy_product_id']);

        // On the home page: a buy button for the plain product, a link to its page for the others.
        Banner::query()->whereNotIn('product_id', [$plain->id, $sized->id])->delete();
        Banner::query()->whereNotNull('url')->delete();
        $this->app->forgetScopedInstances();

        $home = $this->get(route('home'))->assertOk()
            ->assertSee('<input type="hidden" name="product_id" value="'.$plain->id.'">', false)
            ->assertSee('name="buy_now" value="1"', false)
            ->assertSee('href="'.$sized->url().'"', false);

        // The button buys it: straight to the order form.
        preg_match('/<form method="POST" action="([^"]+)" id="banner-buy-/', $home->getContent(), $form);
        $this->assertSame(route('cart.items.store'), $form[1] ?? null);
        $this->post(route('cart.items.store'), ['product_id' => $plain->id, 'buy_now' => 1])->assertRedirect('/commande');
    }

    public function test_the_list_and_featured_cards_follow_the_same_rule(): void
    {
        // "Les incontournables de la semaine" and "Produits vedettes" draw these cards ("Populaires": the usual card).
        $plain = Product::factory()->create(['price' => 5000, 'stock' => 10]);
        $onSale = Product::factory()->create(['price' => 8000, 'stock' => 10]);
        $onSale->defaultVariant->update(['compare_at_price' => 10000]);
        $sized = Product::factory()->create(['stock' => 10]);
        app(StockManager::class)->createVariant($sized, ['sku' => 'LISTE-L', 'price' => 5000], 10);

        foreach (['list-card', 'featured-card'] as $card) {
            $html = fn (Product $product) => Blade::render('<x-product.'.$card.' :product="$product" />', ['product' => $product->fresh()]);

            $this->assertStringContainsString('name="buy_now" value="1" aria-label="Acheter « '.e($plain->name).' »"', $html($plain), $card);
            $this->assertStringContainsString('href="'.$onSale->url().'" aria-label="Acheter « '.e($onSale->name).' » (voir l’offre)"', $html($onSale), $card);
            $this->assertStringContainsString('href="'.$sized->url().'" aria-label="Acheter « '.e($sized->name).' » (choisir une option)"', $html($sized), $card);
        }
    }
}
