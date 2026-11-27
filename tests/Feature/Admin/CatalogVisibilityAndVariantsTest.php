<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Enums\StockMovementReason;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Catalog\StockManager;
use App\Services\Catalog\VariantGenerator;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Back-office catalogue: categories and brands shown or hidden in bulk, stock tracking switched off per product,
 * and variants made from free options.
 */
class CatalogVisibilityAndVariantsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());
    }

    public function test_hiding_a_category_takes_its_sub_categories_and_products_off_the_site(): void
    {
        $parent = Category::factory()->create(['name' => 'Maison']);
        $child = Category::factory()->create(['name' => 'Cuisine', 'parent_id' => $parent->id]);
        $product = Product::factory()->create(['category_id' => $child->id]);

        Livewire::test(ListCategories::class)
            ->selectTableRecords([$parent->getKey()])
            ->callAction(TestAction::make('hideSelected')->table()->bulk());

        $this->assertFalse($child->fresh()->is_visible);
        $this->assertFalse(Product::query()->active()->whereKey($product->id)->exists());
        $this->get(route('categories.show', $child))->assertNotFound();
        $this->get($product->url())->assertNotFound();

        Livewire::test(ListCategories::class)
            ->selectTableRecords([$parent->getKey()])
            ->callAction(TestAction::make('showSelected')->table()->bulk());

        $this->get(route('categories.show', $child))->assertOk();
        $this->get($product->url())->assertOk();
    }

    public function test_bulk_deletion_keeps_categories_holding_products_and_brands_are_hidden_or_deleted_in_bulk(): void
    {
        $empty = Category::factory()->create();
        $stocked = Category::factory()->create();
        Product::factory()->create(['category_id' => $stocked->id]);

        Livewire::test(ListCategories::class)
            ->selectTableRecords([$empty->getKey(), $stocked->getKey()])
            ->callAction(TestAction::make('deleteSelected')->table()->bulk());

        $this->assertSoftDeleted($empty);
        $this->assertNotSoftDeleted($stocked);

        [$hidden, $deleted] = Brand::factory()->count(2)->create();
        Livewire::test(ListBrands::class)
            ->selectTableRecords([$hidden->getKey()])
            ->callAction(TestAction::make('hideSelected')->table()->bulk())
            ->selectTableRecords([$deleted->getKey()])
            ->callAction(TestAction::make('deleteSelected')->table()->bulk());

        $this->assertFalse($hidden->fresh()->is_visible);
        $this->get(route('brands.show', $hidden))->assertNotFound();
        $this->assertSoftDeleted($deleted);
    }

    public function test_a_product_without_stock_tracking_stays_on_sale_and_gets_its_stock_back(): void
    {
        $product = Product::factory()->create(['stock' => 0]);
        $variant = $product->defaultVariant;

        $product->update(['track_stock' => false]);
        $this->assertSame(StockManager::UNTRACKED_STOCK, $variant->fresh()->stock);

        app(CartManager::class)->add($variant->fresh(), 3);
        $this->assertSame(StockManager::UNTRACKED_STOCK, $variant->fresh()->stock);
        app(StockManager::class)->adjust($variant->fresh(), -3, StockMovementReason::Sale);
        $this->assertSame(StockManager::UNTRACKED_STOCK, $variant->fresh()->stock);

        $product->update(['track_stock' => true]);
        $this->assertSame(0, $variant->fresh()->stock);
    }

    public function test_free_options_make_one_variant_per_combination_and_replace_the_single_variant(): void
    {
        $product = Product::factory()->create(['price' => 7000]);

        $created = app(VariantGenerator::class)->generate($product, [
            ['name' => 'Taille', 'values' => ['XL', '2XL']],
            ['name' => 'Modèle', 'values' => ['Col rond', 'Col V', 'col v']],
        ], price: 7000, replaceSingle: true);

        $this->assertSame(4, $created);
        $variants = $product->variants()->with('attributeValues')->get();
        $this->assertCount(4, $variants);
        $this->assertSame(1, $variants->where('is_default', true)->count());
        $this->assertContains('Taille : 2XL, Modèle : Col V', $variants->map->label()->all());

        // Same options again: nothing new.
        $this->assertSame(0, app(VariantGenerator::class)->generate($product, [['name' => 'taille', 'values' => ['XL']], ['name' => 'modèle', 'values' => ['Col rond']]], price: 7000));
    }
}
