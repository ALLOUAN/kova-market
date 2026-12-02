<?php

namespace App\Services\Storefront;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\Cart\CartLine;
use App\Services\Cart\CartSummary;
use Illuminate\Support\Str;

/**
 * Audience measurement (F-155, F-156): Google Analytics 4, Meta and TikTok pixels, identifiers set in the store
 * settings. The page only carries the identifiers and its e-commerce events; public/assets/js/analytics.js loads
 * the trackers once the visitor accepts, never before. Pages add their events to the current request, redirects
 * hand theirs to the next page through the session, and answers to background requests (add to cart, favourites,
 * newsletter) carry theirs. Each event has an id, also given to its copy sent by the server to Meta
 * (MetaConversions), so that Meta counts it once.
 */
class Analytics
{
    public const CONSENT_COOKIE = 'kova_consent';

    private const FLASH = 'analytics_events';

    /** The cart content last reported as "begin_checkout" in the session; forgotten once the order is placed. */
    public const CHECKOUT_KEY = 'analytics_checkout';

    public function __construct(private MetaConversions $conversions) {}

    /**
     * Advertising pixels kept as lists in the settings (Paramètres › Audience), beside the main Meta and TikTok
     * pixels: the extra Meta and TikTok pixels (another page, an agency), Snapchat, Pinterest and Google Ads.
     */
    public const PIXEL_LISTS = ['meta_pixel_more', 'tiktok_pixel_more', 'snapchat_pixels', 'pinterest_tags', 'google_ads'];

    /**
     * Every tracker the page loads after consent. Meta and TikTok: the main pixel first (the one Meta's Conversions
     * API also feeds), then the others; Google Ads: "AW-…" accounts, each with the label of its purchase conversion.
     *
     * @return array{ga4: ?string, meta: list<string>, tiktok: list<string>, snapchat: list<string>, pinterest: list<string>, google_ads: list<array{id: string, label: ?string}>}
     */
    public function trackers(): array
    {
        return [
            'ga4' => Setting::get('analytics.ga4_id') ?: null,
            'meta' => self::ids([Setting::get('analytics.meta_pixel_id'), ...self::pixelList('meta_pixel_more')]),
            'tiktok' => self::ids([Setting::get('analytics.tiktok_pixel_id'), ...self::pixelList('tiktok_pixel_more')]),
            'snapchat' => self::pixelList('snapchat_pixels'),
            'pinterest' => self::pixelList('pinterest_tags'),
            'google_ads' => collect(self::pixelList('google_ads'))
                ->map(function (string $entry): array {
                    [$id, $label] = array_pad(explode('/', $entry, 2), 2, null);

                    return ['id' => strtoupper($id), 'label' => filled($label) ? $label : null];
                })
                ->unique('id')->values()->all(),
        ];
    }

    /**
     * One of the PIXEL_LISTS, as typed in the back-office (a JSON list).
     *
     * @return list<string>
     */
    public static function pixelList(string $key): array
    {
        $typed = json_decode((string) Setting::get("analytics.{$key}"), true);

        return self::ids(is_array($typed) ? $typed : []);
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<string>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($id) => trim((string) $id), $ids), 'filled')));
    }

    /**
     * The names of the services in use, for the settings' header band.
     *
     * @return list<string>
     */
    public function trackerNames(): array
    {
        $trackers = $this->trackers();
        $names = ['ga4' => 'Google Analytics', 'meta' => 'Meta', 'tiktok' => 'TikTok', 'snapchat' => 'Snapchat', 'pinterest' => 'Pinterest', 'google_ads' => 'Google Ads'];

        return collect($names)
            ->filter(fn (string $name, string $key) => filled($trackers[$key]))
            ->map(fn (string $name, string $key) => is_array($trackers[$key]) && count($trackers[$key]) > 1 ? $name.' ×'.count($trackers[$key]) : $name)
            ->values()->all();
    }

    public function enabled(): bool
    {
        return array_filter($this->trackers()) !== [];
    }

    /** Texts of the cookie banner, editable in Paramètres › Audience. */
    public const BANNER_TEXTS = [
        'title' => 'Nous respectons votre vie privée',
        'message' => 'Avec votre accord, nous mesurons la fréquentation du site et l’efficacité de nos publicités. Sans accord, rien de tout cela n’est chargé.',
        'accept' => 'Accepter',
        'decline' => 'Refuser',
    ];

    /**
     * Whether the cookie banner (and the footer's "Gérer les cookies") is shown: always while a tracker is set —
     * consent is then required — and otherwise as chosen in the back-office (shown by default).
     */
    public function showsConsentBanner(): bool
    {
        return $this->enabled() || Setting::get('cookies.always', '1') !== '0';
    }

    public function bannerText(string $key): string
    {
        return (string) (Setting::get("cookies.{$key}") ?: self::BANNER_TEXTS[$key]);
    }

    /** Bing Webmaster Tools ownership code (Paramètres › Audience): the "msvalidate.01" tag. */
    public function bingToken(): ?string
    {
        return Setting::get('analytics.bing_token') ?: null;
    }

    public function searchConsoleToken(): ?string
    {
        return Setting::get('analytics.search_console_token') ?: null;
    }

    /** Meta's domain verification code (Paramètres › Audience): the "facebook-domain-verification" tag. */
    public function facebookDomainToken(): ?string
    {
        return Setting::get('analytics.facebook_domain_token') ?: null;
    }

    /**
     * The page view of the page being rendered: its id, given to the pixel's "PageView", and its copy sent by the
     * server (Conversions API, consent only) with the same id, so that Meta counts it once.
     */
    public function pageView(): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $id = 'page-'.Str::uuid();
        $this->conversions->send('page_view', [], $id, request());

        return $id;
    }

    /**
     * Adds an event to the page being rendered.
     *
     * @param  array<string, mixed>  $params
     */
    public function track(string $name, array $params, ?string $id = null, bool $toServer = true): void
    {
        $event = $this->event($name, $params, $id, $toServer);

        // Kept on the request itself, so an instance outliving a request (tests, workers) never mixes pages.
        request()->attributes->set(self::FLASH, [...request()->attributes->get(self::FLASH, []), $event]);
    }

    /**
     * Hands an event to the next page (an action that redirects, e.g. adding to the cart).
     *
     * @param  array<string, mixed>  $params
     */
    public function trackOnNextPage(string $name, array $params, ?string $id = null, bool $toServer = true): void
    {
        if (! $this->enabled()) {
            return;
        }

        session()->flash(self::FLASH, [...session()->get(self::FLASH, []), $this->event($name, $params, $id, $toServer)]);
    }

    /**
     * Adds an event to the page, or to the next one when the action redirects, or to the answer of a background
     * request (see currentEvents()).
     *
     * @param  array<string, mixed>  $params
     */
    public function trackAction(string $name, array $params): void
    {
        request()->expectsJson() ? $this->track($name, $params) : $this->trackOnNextPage($name, $params);
    }

    /**
     * @return list<array{name: string, id: string, params: array<string, mixed>}>
     */
    public function events(): array
    {
        return [...session()->get(self::FLASH, []), ...$this->currentEvents()];
    }

    /**
     * The events of this request only, for the answer of a background request (public/assets/js/analytics.js
     * sends them with window.kovaTrack).
     *
     * @return list<array{name: string, id: string, params: array<string, mixed>}>
     */
    public function currentEvents(): array
    {
        return $this->enabled() ? request()->attributes->get(self::FLASH, []) : [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{name: string, id: string, params: array<string, mixed>}
     */
    private function event(string $name, array $params, ?string $id = null, bool $toServer = true): array
    {
        $id ??= (string) Str::uuid();

        if ($toServer) {
            $this->conversions->send($name, $params, $id, request());
        }

        return ['name' => $name, 'id' => $id, 'params' => $params];
    }

    /**
     * A product list seen on the page (home selections): which products were shown, in which list and position.
     *
     * @param  iterable<Product>  $products
     */
    public function viewItemList(string $listId, string $listName, iterable $products): void
    {
        $items = collect($products)->values()
            ->map(fn (Product $product, int $index) => [...self::listItem($product), 'index' => $index, 'item_list_id' => $listId, 'item_list_name' => $listName])
            ->all();

        if ($items !== []) {
            $this->track('view_item_list', ['item_list_id' => $listId, 'item_list_name' => $listName, 'items' => $items]);
        }
    }

    /**
     * Home banners seen on the page (GA4 "promotions"): which banner, in which slot.
     *
     * @param  iterable<array<string, mixed>>  $banners  banners as given to the home page partials
     */
    public function viewPromotions(iterable $banners): void
    {
        $promotions = collect($banners)->filter()->map(fn (array $banner) => self::promotion($banner))->values()->all();

        if ($promotions !== []) {
            $this->track('view_promotion', ['items' => $promotions]);
        }
    }

    /**
     * What a product card carries for "select_item" when clicked (public/assets/js/analytics.js).
     *
     * @return array<string, mixed>
     */
    public static function listItem(Product $product): array
    {
        return array_filter([
            // The default variant's reference, as the other e-commerce events, when loaded; else the product id.
            'item_id' => $product->relationLoaded('defaultVariant') && $product->defaultVariant ? $product->defaultVariant->sku : (string) $product->id,
            'item_name' => $product->name,
            'item_brand' => $product->relationLoaded('brand') ? $product->brand?->name : null,
            'item_category' => $product->relationLoaded('category') ? $product->category?->name : null,
            'price' => $product->price,
        ], fn ($value) => $value !== null);
    }

    /**
     * What a home banner carries for "view_promotion" and "select_promotion".
     *
     * @param  array<string, mixed>  $banner
     * @return array<string, string>
     */
    public static function promotion(array $banner): array
    {
        return array_filter([
            'promotion_id' => isset($banner['id']) ? 'banner-'.$banner['id'] : null,
            'promotion_name' => trim(($banner['highlight'] ?? '').' '.($banner['title'] ?? '')) ?: null,
            'creative_name' => isset($banner['image']) ? basename((string) $banner['image']) : null,
            'creative_slot' => $banner['placement'] ?? null,
        ]);
    }

    public function viewItem(Product $product): void
    {
        $variant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();

        $this->track('view_item', $this->value([$this->item($product, $variant, 1)]));
    }

    public function addToCart(ProductVariant $variant, int $quantity): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->trackAction('add_to_cart', $this->value([$this->item($variant->product, $variant, $quantity)]));
    }

    public function addToWishlist(Product $product): void
    {
        if (! $this->enabled()) {
            return;
        }

        $product->loadMissing('defaultVariant.attributeValues', 'brand', 'category');
        $this->trackAction('add_to_wishlist', $this->value([$this->item($product, $product->defaultVariant, 1)]));
    }

    /**
     * A search of the catalogue, with the number of products found.
     */
    public function search(string $term, int $results): void
    {
        $this->track('search', ['search_term' => $term, 'results' => $results]);
    }

    /**
     * A newsletter sign-up ("Lead" for Meta).
     */
    public function lead(string $source): void
    {
        if ($this->enabled()) {
            $this->trackAction('generate_lead', ['method' => 'newsletter-'.$source]);
        }
    }

    /**
     * A customer account created ("CompleteRegistration" for Meta), once signed in: the account's e-mail and phone
     * help Meta recognise them.
     */
    public function signUp(): void
    {
        if ($this->enabled()) {
            $this->trackOnNextPage('sign_up', ['method' => 'site']);
        }
    }

    /**
     * A message to the store (contact form; WhatsApp clicks are reported by the browser alone).
     */
    public function contact(string $method): void
    {
        if ($this->enabled()) {
            $this->trackOnNextPage('contact', ['method' => $method]);
        }
    }

    /**
     * Leaving for CinetPay's page: known to the server only, the browser goes straight to CinetPay.
     */
    public function addPaymentInfo(Order $order): void
    {
        $this->conversions->send('add_payment_info', [...self::purchaseParams($order), 'payment_type' => 'cinetpay'], 'payment-info-'.$order->number, request());
    }

    public function beginCheckout(CartSummary $summary): void
    {
        $items = $summary->lines->filter->available
            ->map(fn (CartLine $line) => $this->item($line->product, $line->variant, $line->quantity))
            ->values()->all();

        if ($items === []) {
            return;
        }

        $params = [...$this->value($items), 'coupon' => $summary->couponApplies() ? $summary->coupon->code : null];

        // Once per cart content: a reload of the order form, or its return after a field error, is not a new
        // checkout. A changed cart (another product, quantity or code) is.
        $fingerprint = substr(hash('sha256', json_encode([$params['value'], $params['coupon'], array_map(fn (array $item) => [$item['item_id'], $item['quantity']], $items)])), 0, 20);

        if (session()->get(self::CHECKOUT_KEY) === $fingerprint) {
            return;
        }

        session()->put(self::CHECKOUT_KEY, $fingerprint);

        // The id is this visitor's own (Meta merges every event sharing an id: two customers ordering the same
        // product must stay two checkouts); the browser and the server send it alike, so Meta keeps one of the two.
        $this->track('begin_checkout', $params, 'checkout-'.substr(hash('sha256', session()->getId().'|'.$fingerprint), 0, 20));
    }

    /** An order older than this, shown again (from the account), is not a sale to report any more. */
    public const PURCHASE_WINDOW_HOURS = 24;

    /**
     * The sale, on the order's confirmation page, the first time it is shown. Its server copy goes through
     * MetaConversions::purchase(), with the same id.
     *
     * Decided from the order itself, not handed over in the session: a background request of the order form (the
     * contact details kept for an abandoned cart, sent when a field is left, e.g. by touching "Valider ma
     * commande") could write the session back over the event and lose it.
     */
    public function purchase(Order $order): void
    {
        // Once per order, kept on the order itself: a reload, coming back later, from another device or after
        // logging in, shows the order without reporting it again.
        if (! $this->enabled()
            || $order->created_at?->lt(now()->subHours(self::PURCHASE_WINDOW_HOURS))
            || ! $order->claimPurchaseReport('purchase_shown_at')) {
            return;
        }

        $this->track('purchase', self::purchaseParams($order->loadMissing('items')), self::purchaseEventId($order), toServer: false);
    }

    /**
     * The sale on the page being answered: the short page that takes an online payment on to CinetPay, so that the
     * pixel hears of the order before the browser leaves the store. False when there is nothing to report (no
     * tracker, or already reported).
     */
    public function purchaseOnThisPage(Order $order): bool
    {
        if (! $this->enabled() || ! $order->claimPurchaseReport('purchase_shown_at')) {
            return false;
        }

        $this->track('purchase', self::purchaseParams($order), self::purchaseEventId($order), toServer: false);

        return true;
    }

    /** The same for the browser and the server, so that Meta counts the sale once. */
    public static function purchaseEventId(Order $order): string
    {
        return 'purchase-'.$order->number;
    }

    /**
     * @return array<string, mixed>
     */
    public static function purchaseParams(Order $order): array
    {
        return [
            'transaction_id' => $order->number,
            'currency' => config('storefront.currency'),
            'value' => $order->total,
            'shipping' => $order->shipping_fee,
            'coupon' => $order->coupon_code,
            'items' => $order->items->map(fn (OrderItem $item) => [
                'item_id' => $item->sku,
                'item_name' => $item->product_name,
                'item_variant' => $item->variant_label,
                ...($item->saleQuantity()->unit->isMeasured()
                    ? ['price' => $item->line_total, 'quantity' => 1]
                    : ['price' => $item->unit_price, 'quantity' => $item->quantity]),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Product $product, ?ProductVariant $variant, int $quantity): array
    {
        $price = $variant?->currentPrice() ?? $product->price;
        $rules = $product->saleQuantity();

        // GA4 counts whole items: a quantity sold by weight or volume is one item at the price of that quantity.
        if ($rules->unit->isMeasured()) {
            [$price, $quantity] = [$rules->lineTotal($price, max($rules->minimum(), $quantity)), 1];
        }

        return array_filter([
            'item_id' => $variant?->sku ?? (string) $product->id,
            'item_name' => $product->name,
            'item_brand' => $product->brand?->name,
            'item_category' => $product->category?->name,
            'item_variant' => $variant && $variant->attributeValues->isNotEmpty() ? $variant->label() : null,
            'price' => $price,
            'quantity' => $quantity,
        ], fn ($value) => $value !== null);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private function value(array $items): array
    {
        return [
            'currency' => config('storefront.currency'),
            'value' => collect($items)->sum(fn (array $item) => $item['price'] * $item['quantity']),
            'items' => $items,
        ];
    }
}
