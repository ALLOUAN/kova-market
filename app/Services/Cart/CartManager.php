<?php

namespace App\Services\Cart;

use App\Enums\CouponType;
use App\Models\BundleOffer;
use App\Models\BundleOfferItem;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Commune;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Catalog\BundleOffers;
use App\Services\Promotions\CouponException;
use App\Services\Promotions\CouponValidator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The visitor's cart (F-040 to F-044): a guest cart is found through a 30-day cookie (the X-Cart-Token header
 * for the API, F-160), a signed-in customer's cart through the account, and the guest cart joins the account at
 * sign-in. Quantities never exceed the stock.
 */
class CartManager
{
    public const COOKIE = 'kova_cart';

    /** Header carrying the guest cart token for API clients, which keep no cookies. */
    public const HEADER = 'X-Cart-Token';

    /**
     * Largest quantity a request may ask for, in base units (100 kg in grams). Each product then applies its own
     * ceiling, 99 units by default (App\Support\SaleQuantity).
     */
    public const MAX_QUANTITY = 100_000;

    /**
     * Session key of the express purchase ("Acheter maintenant"): a cart of its own holding only the product being
     * bought, used by the order form instead of the visitor's cart, which is left aside untouched. Leaving the order
     * form for another page (EndExpressPurchase) or adding to the cart puts the product back in the cart.
     */
    public const EXPRESS = 'cart.express';

    private ?Cart $cart = null;

    /** Request the cached cart belongs to: the instance may outlive a request (tests, long-running workers). */
    private ?int $resolvedFor = null;

    public function __construct(private CouponValidator $coupons) {}

    public function current(): ?Cart
    {
        if ($this->resolvedFor !== spl_object_id($this->request())) {
            $this->cart = $this->find();
            $this->resolvedFor = spl_object_id($this->request());
        }

        return $this->cart;
    }

    public function currentOrCreate(): Cart
    {
        if ($cart = $this->current()) {
            return $cart;
        }

        $this->cart = Cart::create([
            'token' => (string) Str::uuid(),
            'user_id' => $this->request()->user()?->getKey(),
            'expires_at' => now()->addDays(Cart::LIFETIME_DAYS),
        ]);
        $this->rememberInCookie($this->cart);

        return $this->cart;
    }

    /**
     * Adds units of a variant; returns the quantity now in the cart (capped to the stock).
     *
     * @throws CartException
     */
    public function add(ProductVariant $variant, int $quantity): int
    {
        $variant->loadMissing('product');

        if (! $variant->product->isOnSite()) {
            throw new CartException('Ce produit n’est plus en vente.');
        }

        if ($variant->stock === 0) {
            throw new CartException('Ce produit est épuisé.');
        }

        $rules = $variant->product->saleQuantity();

        if ($rules->normalize($rules->minimum(), $variant->stock) === 0) {
            throw new CartException('Il ne reste que '.$rules->format($variant->stock).' de ce produit : moins que la quantité minimale ('.$rules->format($rules->minimum()).').');
        }

        $cart = $this->currentOrCreate();
        // The product alone: never the line of a bundle.
        $item = $cart->items()->whereNull('bundle_group')->firstOrNew(['product_variant_id' => $variant->getKey()]);
        // A bare "add" adds one step: one piece, or 250 g of a product sold by the kilo.
        $item->quantity = $this->cap(($item->exists ? $item->quantity : 0) + max($rules->step(), $quantity), $variant);
        $item->save();

        $this->touch($cart);

        return $item->quantity;
    }

    /**
     * Adds a bundle: one line per product, in the chosen variants, sharing one group so that they are priced together.
     * Returns the number of articles added.
     *
     * @param  array<int|string, int|string>  $variantIds  variant id by bundle item id (the default variant otherwise)
     *
     * @throws CartException
     */
    public function addBundle(BundleOffer $bundle, array $variantIds = []): int
    {
        $bundle = app(BundleOffers::class)->active()->firstWhere('id', $bundle->id)
            ?? throw new CartException('Ce bundle n’est plus disponible.');

        $lines = $bundle->items->map(function (BundleOfferItem $item) use ($bundle, $variantIds): array {
            $wanted = $bundle->disable_variants ? null : ($variantIds[$item->id] ?? null);
            $variant = ($wanted ? $item->product->variants->firstWhere('id', (int) $wanted) : null)
                ?? $item->product->variants->firstWhere('is_default', true)
                ?? $item->product->variants->first();

            if ($variant === null || $variant->stock < $item->quantity) {
                throw new CartException("Plus assez de « {$item->product->name} » en stock pour ce bundle.");
            }

            return [$variant, $item->quantity];
        });

        $cart = $this->currentOrCreate();
        $group = (string) Str::uuid();

        DB::transaction(fn () => $lines->each(fn (array $line) => $cart->items()->create([
            'product_variant_id' => $line[0]->getKey(),
            'bundle_offer_id' => $bundle->getKey(),
            'bundle_group' => $group,
            'quantity' => $line[1],
        ])));

        $this->touch($cart);

        return (int) $lines->sum(fn (array $line) => $line[1]);
    }

    /**
     * Another variant (size, colour…) of the same product for a line of the cart, chosen there: the quantity follows,
     * capped to the new variant's stock, and joins the line already holding that variant if there is one. A bundle line
     * keeps its variant. Returns the quantity kept.
     *
     * @throws CartException
     */
    public function changeVariant(CartItem $item, ProductVariant $variant): int
    {
        if ($item->bundle_group !== null || $variant->product_id !== $item->variant->product_id) {
            throw new CartException('Cette option ne peut pas être choisie pour cet article.');
        }

        if ($variant->is($item->variant)) {
            return $item->quantity;
        }

        if ($variant->stock === 0) {
            throw new CartException('Cette option est épuisée.');
        }

        $kept = DB::transaction(function () use ($item, $variant): int {
            $same = $item->cart->items()->whereNull('bundle_group')->where('product_variant_id', $variant->getKey())->first();

            if ($same) {
                $same->update(['quantity' => $this->cap($same->quantity + $item->quantity, $variant)]);
                $item->delete();

                return $same->quantity;
            }

            $item->update(['product_variant_id' => $variant->getKey(), 'quantity' => $this->cap($item->quantity, $variant)]);

            return $item->quantity;
        });

        $this->touch($item->cart);

        return $kept;
    }

    /**
     * Sets a line quantity (0 removes the line); returns the quantity kept.
     */
    public function update(CartItem $item, int $quantity): int
    {
        if ($quantity <= 0) {
            $this->remove($item);

            return 0;
        }

        // A bundle line keeps the quantity of its bundle.
        if ($item->bundle_group !== null) {
            return $item->quantity;
        }

        $item->update(['quantity' => $this->cap($quantity, $item->variant)]);
        $this->touch($item->cart);

        return $item->quantity;
    }

    public function remove(CartItem $item): void
    {
        // A bundle goes as a whole: its lines alone would lose the bundle price anyway.
        $item->bundle_group !== null
            ? CartItem::query()->where('cart_id', $item->cart_id)->where('bundle_group', $item->bundle_group)->delete()
            : $item->delete();
        $this->touch($item->cart);
    }

    /**
     * A line of the visitor's own cart, or null (a line of another cart is never reachable).
     */
    public function findItem(int $itemId): ?CartItem
    {
        return $this->current()?->items()->whereKey($itemId)->first();
    }

    /**
     * A line of the current cart by the public id the site's addresses use (the API keeps the numeric id).
     */
    public function findItemByPublicId(string $publicId): ?CartItem
    {
        return $this->current()?->items()->where('public_id', $publicId)->first();
    }

    public function chooseCommune(Commune $commune): void
    {
        if (! $commune->isDeliverable()) {
            throw new CartException('La livraison n’est pas disponible pour cette commune.');
        }

        $cart = $this->currentOrCreate();
        $cart->update(['commune_id' => $commune->getKey()]);
        $this->touch($cart);
    }

    /**
     * Attaches a promo code to the cart once it passes every check on the current contents (F-042).
     * A cart holds one code: a new code replaces the previous one.
     *
     * @throws CartException|CouponException
     */
    public function applyCoupon(Coupon $coupon): void
    {
        $summary = $this->summary();

        if ($summary->count() === 0) {
            throw new CartException('Ajoutez des articles au panier avant de saisir un code promo.');
        }

        $user = $this->request()->user();
        $this->coupons->discount($coupon, $this->basket($summary->lines), $user?->phone, $user);

        $summary->cart->update(['coupon_id' => $coupon->getKey()]);
        $this->touch($summary->cart);
    }

    public function removeCoupon(): void
    {
        if ($cart = $this->current()) {
            $cart->update(['coupon_id' => null]);
            $this->touch($cart);
        }
    }

    /**
     * Goods lines as the promo code sees them: the product and what its available units cost.
     *
     * @param  Collection<int, CartLine>  $lines
     * @return Collection<int, array{product: Product, amount: int}>
     */
    public function basket(Collection $lines): Collection
    {
        return $lines->filter->available
            ->map(fn (CartLine $line) => ['product' => $line->product, 'amount' => $line->total()])
            ->values();
    }

    /**
     * "Acheter maintenant": a new express cart becomes the current one, for this product alone (the commune already
     * chosen in the cart kept). A previous express purchase left unfinished joins the cart first.
     */
    public function startExpress(): Cart
    {
        $this->endExpress();
        $main = $this->current();

        $this->cart = Cart::create([
            'token' => (string) Str::uuid(),
            'commune_id' => $main?->commune_id,
            'expires_at' => now()->addDays(Cart::LIFETIME_DAYS),
        ]);
        $this->resolvedFor = spl_object_id($this->request());
        $this->request()->session()->put(self::EXPRESS, $this->cart->token);

        return $this->cart;
    }

    public function inExpress(): bool
    {
        return $this->request()->hasSession() && $this->request()->session()->has(self::EXPRESS);
    }

    /**
     * The express purchase ends: its product joins the visitor's cart (when it was left unfinished), or nothing
     * is kept ($keep false: the order was placed).
     */
    public function endExpress(bool $keep = true): void
    {
        if (! $this->inExpress()) {
            return;
        }

        $express = $this->expressCart();
        $this->request()->session()->forget(self::EXPRESS);
        $this->resolvedFor = null;

        // Gone, or somehow the visitor's own cart too (its cookie): nothing to move, nothing to delete.
        if (! $express || $this->find()?->is($express)) {
            $this->resolvedFor = null;

            return;
        }

        $main = null;

        DB::transaction(function () use ($express, $keep, &$main): void {
            if ($keep && $express->items()->exists()) {
                $main = $this->currentOrCreate();
                $this->moveItems($express, $main);
                // The contact typed on the order form stays for the abandoned-cart reminder.
                $main->update([
                    'commune_id' => $main->commune_id ?? $express->commune_id,
                    'contact_name' => $main->contact_name ?? $express->contact_name,
                    'contact_phone' => $main->contact_phone ?? $express->contact_phone,
                    'contact_email' => $main->contact_email ?? $express->contact_email,
                    'checkout_started_at' => $main->checkout_started_at ?? $express->checkout_started_at,
                ]);
            }

            $express->items()->delete();
            $express->delete();
        });

        // The visitor's cart is the current one again for the rest of this request (a cart just made for the
        // product has no cookie on this request yet).
        $this->cart = $main?->refresh();
        $this->resolvedFor = $main ? spl_object_id($this->request()) : null;
    }

    /**
     * At sign-in, the guest cart joins the customer's cart (quantities added, capped to the stock).
     */
    public function mergeGuestCartInto(User $user): void
    {
        $guest = $this->guestCart();

        if (! $guest) {
            return;
        }

        DB::transaction(function () use ($guest, $user): void {
            $owned = Cart::where('user_id', $user->getKey())->first();

            if (! $owned) {
                $guest->update(['user_id' => $user->getKey(), 'expires_at' => now()->addDays(Cart::LIFETIME_DAYS)]);

                return;
            }

            $this->moveItems($guest, $owned);

            $owned->update([
                'commune_id' => $owned->commune_id ?? $guest->commune_id,
                'coupon_id' => $owned->coupon_id ?? $guest->coupon_id,
            ]);
            $guest->delete();
        });

        $this->resolvedFor = null;
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public function summary(): CartSummary
    {
        $cart = $this->current();
        $cart?->load(['items.variant.product.category', 'items.variant.attributeValues.attribute', 'items.bundleOffer', 'commune.zone', 'coupon']);
        // Bundle lines are priced with the other lines of their bundle: each line reaches the cart already loaded.
        $cart?->items->each(fn (CartItem $item) => $item->setRelation('cart', $cart));

        $lines = collect($cart?->items ?? [])->map(fn (CartItem $item) => new CartLine($item));
        $subtotal = $lines->sum(fn (CartLine $line) => $line->total());

        // The code is checked again on every display, so the discount follows each change of the cart.
        [$coupon, $discount, $issue] = [$cart?->coupon, 0, null];

        if ($coupon && $subtotal > 0) {
            try {
                $user = $this->request()->user();
                $discount = $this->coupons->discount($coupon, $this->basket($lines), $user?->phone, $user);
            } catch (CouponException $exception) {
                $issue = $exception->getMessage();
            }
        }

        $commune = $cart?->commune?->isDeliverable() ? $cart->commune : null;
        // The zone's own free-delivery threshold once a commune is chosen, else the store's general one.
        $threshold = $commune ? $commune->zone->freeShippingThreshold() : Setting::get('delivery.free_shipping_threshold');
        $threshold = filled($threshold) ? (int) $threshold : null;
        $free = $threshold !== null && $subtotal >= $threshold && $subtotal > 0;
        $freeByCoupon = $coupon !== null && $issue === null && $coupon->type === CouponType::FreeShipping;
        // Every product ordered is « Livraison gratuite » (product setting): no delivery fee. One product without it, and
        // the zone's fee applies (else any small free-delivery item would carry the whole cart).
        $ordered = $lines->filter->available;
        $productsShipFree = $ordered->isNotEmpty() && $ordered->every(fn (CartLine $line) => (bool) $line->product->free_shipping);

        return new CartSummary(
            cart: $cart,
            lines: $lines,
            subtotal: $subtotal,
            commune: $commune,
            // No goods, no delivery: an emptied cart (after an order) keeps its commune but costs nothing.
            shippingFee: $commune && $subtotal > 0 ? ($freeByCoupon || $productsShipFree ? 0 : $commune->zone->feeFor($subtotal)) : null,
            freeShipping: $free,
            freeShippingThreshold: $threshold,
            coupon: $coupon,
            discount: $discount,
            couponIssue: $issue,
            minimumOrder: $commune?->zone->min_order,
            productsShipFree: $productsShipFree,
        );
    }

    /**
     * The lines of one cart join another: quantities added (capped to the stock), bundle lines moved as they are.
     */
    private function moveItems(Cart $from, Cart $to): void
    {
        foreach ($from->items()->with('variant')->get() as $item) {
            // Bundle lines move as they are, their group kept.
            if ($item->bundle_group !== null) {
                $item->update(['cart_id' => $to->getKey()]);

                continue;
            }

            $line = $to->items()->whereNull('bundle_group')->firstOrNew(['product_variant_id' => $item->product_variant_id]);
            $line->quantity = $this->cap(($line->exists ? $line->quantity : 0) + $item->quantity, $item->variant);
            $line->save();
        }
    }

    private function expressCart(): ?Cart
    {
        $token = $this->inExpress() ? $this->request()->session()->get(self::EXPRESS) : null;

        return is_string($token)
            ? Cart::where('token', $token)->whereNull('user_id')->where('expires_at', '>=', now())->first()
            : null;
    }

    private function find(): ?Cart
    {
        // An express purchase under way: its own cart, the visitor's one left aside.
        if ($express = $this->expressCart()) {
            return $express;
        }

        if ($user = $this->request()->user()) {
            return Cart::where('user_id', $user->getKey())->first();
        }

        return $this->guestCart();
    }

    private function guestCart(): ?Cart
    {
        $token = $this->request()->cookie(self::COOKIE) ?? $this->request()->header(self::HEADER);

        return is_string($token) && Str::isUuid($token)
            ? Cart::where('token', $token)->whereNull('user_id')->where('expires_at', '>=', now())->first()
            : null;
    }

    private function request(): Request
    {
        return request();
    }

    /**
     * A quantity the product can be sold in (minimum, whole steps, ceiling) within the stock; the minimum when the
     * stock no longer allows it, so the line stays and the cart says what is wrong.
     */
    private function cap(int $quantity, ProductVariant $variant): int
    {
        $rules = $variant->loadMissing('product')->product->saleQuantity();

        return $rules->normalize($quantity, $variant->stock) ?: $rules->minimum();
    }

    private function touch(Cart $cart): void
    {
        $cart->update(['expires_at' => now()->addDays(Cart::LIFETIME_DAYS)]);

        // The express cart lives in the session: the cookie keeps pointing to the visitor's own cart.
        if (! $cart->user_id && ! ($this->inExpress() && $this->request()->session()->get(self::EXPRESS) === $cart->token)) {
            $this->rememberInCookie($cart);
        }
    }

    /**
     * A guest cart reopened from its reminder link: it becomes this visitor's cart again, for 30 more days.
     */
    public function resume(Cart $cart): void
    {
        $cart->update(['expires_at' => now()->addDays(Cart::LIFETIME_DAYS)]);
        $this->rememberInCookie($cart);
    }

    /**
     * Contact typed on the order form, kept with the visitor's cart (nothing is created for an empty cart).
     */
    public function rememberContact(?string $name, ?string $phone, ?string $email): void
    {
        $cart = $this->current();

        if ($cart === null) {
            return;
        }

        $cart->forceFill(array_filter([
            'contact_name' => filled($name) ? mb_substr(trim($name), 0, 255) : null,
            'contact_phone' => $phone,
            'contact_email' => $email,
        ]) + ['checkout_started_at' => $cart->checkout_started_at ?? now()])->save();
    }

    private function rememberInCookie(Cart $cart): void
    {
        // API clients send the token back in a header: it comes with the cart instead.
        if ($this->request()->is('api/*')) {
            return;
        }

        Cookie::queue(Cookie::make(self::COOKIE, $cart->token, Cart::LIFETIME_DAYS * 24 * 60, httpOnly: true, sameSite: 'lax'));
    }
}
