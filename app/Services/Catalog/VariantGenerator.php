<?php

namespace App\Services\Catalog;

use App\Models\AttributeValue;
use App\Models\BundleItem;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Variants made from free options, as the back-office types them ("Taille : XL, 2XL", "Modèle : Col rond, Col V"):
 * an option or a value that does not exist yet is created, then one variant per combination not already on the
 * product (2 sizes × 2 models = 4 variants).
 */
class VariantGenerator
{
    public function __construct(private StockManager $stock) {}

    /**
     * @param  list<array{name: string, values: list<string>}>  $options
     * @return int number of variants created
     */
    public function generate(Product $product, array $options, int $price, int $openingStock = 0, bool $replaceSingle = false, ?User $user = null): int
    {
        return DB::transaction(function () use ($product, $options, $price, $openingStock, $replaceSingle, $user): int {
            $valueIdsByOption = collect($options)
                ->filter(fn (array $option) => filled($option['name'] ?? null) && ($option['values'] ?? []) !== [])
                ->map(fn (array $option) => collect($option['values'])
                    ->map(fn (string $value) => trim($value))
                    ->filter()
                    ->unique(fn (string $value) => Str::lower($value))
                    ->map(fn (string $value) => $this->value(trim($option['name']), $value)->getKey())
                    ->values()
                    ->all())
                ->filter()
                ->values()
                ->all();

            if ($valueIdsByOption === []) {
                return 0;
            }

            $taken = $product->variants()->with('attributeValues')->get()
                ->map(fn (ProductVariant $variant) => $variant->attributeValues->pluck('id')->sort()->values()->all());
            $single = $product->variants()->count() === 1 ? $product->variants()->first() : null;
            $position = (int) $product->variants()->max('position');
            $created = [];

            foreach ($this->combinations($valueIdsByOption) as $combination) {
                $key = collect($combination)->sort()->values()->all();

                if ($taken->contains($key)) {
                    continue;
                }

                $variant = $this->stock->createVariant($product, [
                    'sku' => $this->freeSku($product),
                    'price' => $price,
                    'is_default' => false,
                    'position' => ++$position,
                ], $openingStock, $user);
                $variant->attributeValues()->sync($combination);
                $created[] = $variant;
            }

            // The former single variant without options gives way to the new ones, when nothing refers to it.
            if ($replaceSingle && $created !== [] && $single !== null && $single->attributeValues()->doesntExist() && $this->isUnused($single)) {
                $single->delete();
                $created[0]->forceFill(['is_default' => true])->save();
            }

            // Storefront summary (colours, variant count) once the options are attached.
            $product->refresh()->syncFromVariants();

            return count($created);
        });
    }

    /**
     * The value of an option, both created when new ("Modèle" then "Col rond"). Matched without regard to case.
     */
    public function value(string $optionName, string $value): AttributeValue
    {
        $attribute = ProductAttribute::query()->whereRaw('LOWER(name) = ?', [Str::lower($optionName)])->first()
            ?? ProductAttribute::create([
                'name' => Str::ucfirst($optionName),
                'slug' => $this->freeSlug($optionName),
                'position' => (int) ProductAttribute::query()->max('position') + 1,
            ]);

        return $attribute->values()->getQuery()->whereRaw('LOWER(value) = ?', [Str::lower($value)])->first()
            ?? AttributeValue::create([
                'attribute_id' => $attribute->getKey(),
                'value' => $value,
                'position' => (int) AttributeValue::query()->where('attribute_id', $attribute->getKey())->max('position') + 1,
            ]);
    }

    /**
     * @param  list<list<int>>  $lists
     * @return list<list<int>>
     */
    private function combinations(array $lists): array
    {
        $result = [[]];

        foreach ($lists as $values) {
            $next = [];

            foreach ($result as $partial) {
                foreach ($values as $value) {
                    $next[] = [...$partial, $value];
                }
            }

            $result = $next;
        }

        return $result;
    }

    private function isUnused(ProductVariant $variant): bool
    {
        return OrderItem::query()->where('product_variant_id', $variant->getKey())->doesntExist()
            && BundleItem::query()->where('product_variant_id', $variant->getKey())->doesntExist();
    }

    private function freeSku(Product $product): string
    {
        $base = StockManager::defaultSku($product);
        $number = $product->variants()->count() + 1;

        while (ProductVariant::query()->where('sku', "{$base}-{$number}")->exists()) {
            $number++;
        }

        return "{$base}-{$number}";
    }

    private function freeSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'option';
        $slug = $base;

        for ($i = 2; ProductAttribute::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
