<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Events\OrderStatusChanged;
use App\Models\Cart;
use App\Models\Commune;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Services\Storefront\Analytics;
use App\Services\Storefront\MetaConversions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Meta pixel events sent at once from background answers, and their copies sent by the server (Conversions API)
 * with the same id, for visitors who accepted the cookies only.
 */
class MetaConversionsTest extends TestCase
{
    use RefreshDatabase;

    private const PIXEL = '123456789012345';

    private Product $product;

    private Commune $commune;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::store(['analytics.meta_pixel_id' => self::PIXEL]);
        config(['services.meta.conversions_token' => 'capi-token', 'services.meta.graph_version' => 'v23.0']);
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $this->commune = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1500, 'delay_label' => 'J+1', 'is_active' => true])->communes()->create(['name' => 'Cocody']);
        $this->product = Product::factory()->create(['name' => 'Enceinte', 'slug' => 'enceinte', 'price' => 45000, 'stock' => 5]);
    }

    public function test_add_to_cart_without_leaving_the_page_reports_at_once_with_the_id_of_its_server_copy(): void
    {
        $this->withCredentials()->withUnencryptedCookie('kova_consent', 'granted')->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.42');

        $response = $this->postJson('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 2])->assertOk();

        $event = $response->json('analytics.0');
        $this->assertSame('add_to_cart', $event['name']);
        $this->assertSame(90000, $event['params']['value']);

        // Not reported a second time on the next page.
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->assertNotContains('add_to_cart', array_column($this->events($this->get('/panier')), 'name'));

        $sent = $this->metaEvents('AddToCart');
        $this->assertCount(1, $sent);
        $this->assertSame($event['id'], $sent[0]['event_id']);
        $this->assertSame([[$this->product->defaultVariant->sku], 2, 90000, 'XOF'], [
            $sent[0]['custom_data']['content_ids'], $sent[0]['custom_data']['num_items'], $sent[0]['custom_data']['value'], $sent[0]['custom_data']['currency'],
        ]);
        $this->assertSame('fb.1.1700000000000.42', $sent[0]['user_data']['fbp']);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v23.0/'.self::PIXEL.'/events' && $request['access_token'] === 'capi-token');
    }

    public function test_without_consent_or_token_the_server_sends_nothing(): void
    {
        $this->withCredentials()->postJson('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1])->assertOk();
        $this->withUnencryptedCookie('kova_consent', 'denied')->postJson('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);

        config(['services.meta.conversions_token' => null]);
        $this->withUnencryptedCookie('kova_consent', 'granted')->postJson('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);

        Http::assertNothingSent();
    }

    public function test_a_cash_on_delivery_order_is_one_purchase_for_meta_whichever_side_reports_it(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted')->withUnencryptedCookie('_fbc', 'fb.1.1700000000000.click');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);

        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '07 01 02 03 04', 'email' => 'koffi@example.ci', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();
        $this->assertSame('fb.1.1700000000000.click', $order->tracking['fbc']);

        $browser = collect($this->events($this->get("/commande/{$order->number}/merci")))->firstWhere('name', 'purchase');
        $server = $this->metaEvents('Purchase');

        $this->assertCount(1, $server);
        $this->assertSame("purchase-{$order->number}", $browser['id']);
        $this->assertSame($browser['id'], $server[0]['event_id']);
        $this->assertSame([91500, $order->number], [$server[0]['custom_data']['value'], $server[0]['custom_data']['order_id']]);
        // Personal data leaves hashed only, the phone with its country code.
        $this->assertSame([hash('sha256', '2250701020304')], $server[0]['user_data']['ph']);
        $this->assertSame([hash('sha256', 'koffi@example.ci')], $server[0]['user_data']['em']);
        $this->assertSame([hash('sha256', 'koffi')], $server[0]['user_data']['fn']);
        $this->assertStringNotContainsString('0701020304', json_encode($server[0]));
    }

    public function test_each_page_view_reaches_meta_from_the_browser_and_the_server_with_one_id(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');

        $first = $this->config($this->get('/produit/enceinte'))['page_view_id'];
        $second = $this->config($this->get('/'))['page_view_id'];

        $this->assertNotSame($first, $second);
        $this->assertSame([$first, $second], array_column($this->metaEvents('PageView'), 'event_id'));

        // Without consent the page still has its id, the server sends nothing.
        $this->withUnencryptedCookie('kova_consent', 'denied')->get('/');
        $this->assertCount(2, $this->metaEvents('PageView'));
    }

    public function test_a_visitor_from_an_ad_gets_one_same_click_id_from_the_browser_and_the_server(): void
    {
        config(['app.url' => 'https://www.kova-market.com']);
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $fbclid = 'IwZXh0bgNhZW0CMTAAAR2AbCdEf_GhIj-KlMn0123_aem_XyZ';

        $response = $this->get('/produit/enceinte?fbclid='.$fbclid);

        // The cookie the pixel reads (and keeps), on the site's domain, holding the click id exactly as received…
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === '_fbc');
        $this->assertNotNull($cookie);
        $this->assertMatchesRegularExpression('/^fb\.1\.\d{13}\.'.preg_quote($fbclid, '/').'$/', $cookie->getValue());
        $this->assertSame(['.kova-market.com', false], [$cookie->getDomain(), $cookie->isHttpOnly()]);

        // …and the very value the server sent Meta.
        $this->assertSame($cookie->getValue(), $this->metaEvents('PageView')[0]['user_data']['fbc']);
    }

    public function test_the_team_browsing_the_store_is_not_sent_to_meta(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $admin = User::factory()->staff(Role::SuperAdmin)->create(['email' => 'admin@kova.test']);

        // Signed in to the back-office, looking at the store: their e-mail is never sent as a customer's.
        $this->actingAs($admin)->get('/produit/enceinte')->assertOk();
        $this->assertSame([], $this->metaEvents());

        // A customer's pages still are, with their e-mail.
        $this->actingAs(User::factory()->create(['email' => 'awa@kova.test']))->get('/produit/enceinte');
        $this->assertSame([hash('sha256', 'awa@kova.test')], $this->metaEvents('PageView')[0]['user_data']['em']);
    }

    public function test_meta_domain_verification_tag(): void
    {
        Setting::store(['analytics.facebook_domain_token' => 'abc123def456ghi789jkl012']);

        $this->get('/')->assertSee('<meta name="facebook-domain-verification" content="abc123def456ghi789jkl012">', false);
    }

    public function test_visiting_and_filling_the_cart_is_never_a_purchase(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');

        $this->assertNotContains('purchase', array_column($this->events($this->get('/')), 'name'));
        $this->assertSame(['view_item'], array_column($this->events($this->get('/produit/enceinte')), 'name'));
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->assertNotContains('purchase', array_column($this->events($this->get('/panier')), 'name'));

        $this->assertSame([], $this->metaEvents('Purchase'));
        $this->assertSame([], $this->metaEvents('InitiateCheckout'));
        $this->assertCount(1, $this->metaEvents('AddToCart'));
    }

    public function test_the_order_form_is_one_initiate_checkout_not_one_per_reload_or_field_error(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);

        $first = collect($this->events($this->get('/commande')))->firstWhere('name', 'begin_checkout');
        $this->assertSame([90000, 'XOF', 2], [$first['params']['value'], $first['params']['currency'], $first['params']['items'][0]['quantity']]);

        // A reload, and a form sent back for a missing field: the same checkout, nothing new, and no purchase.
        $this->assertSame([], array_column($this->events($this->get('/commande')), 'name'));
        $this->from('/commande')->post('/commande', ['customer_name' => 'Koffi Yao', 'payment_method' => 'paiement_livraison'])->assertSessionHasErrors();
        $this->assertSame([], array_column($this->events($this->get('/commande')), 'name'));
        $this->assertSame(0, Order::count());

        $sent = $this->metaEvents('InitiateCheckout');
        $this->assertCount(1, $sent);
        $this->assertSame($first['id'], $sent[0]['event_id']);
        $this->assertSame([[$this->product->defaultVariant->sku], 'product', 2, 90000], [
            $sent[0]['custom_data']['content_ids'], $sent[0]['custom_data']['content_type'], $sent[0]['custom_data']['num_items'], $sent[0]['custom_data']['value'],
        ]);
        $this->assertSame([], $this->metaEvents('Purchase'));

        // Another quantity: a new checkout.
        $this->patch('/panier/articles/'.Cart::sole()->items()->sole()->public_id, ['quantity' => 3]);
        $this->assertSame(3, Cart::sole()->items()->sole()->quantity);
        $this->assertSame(['begin_checkout'], array_column($this->events($this->get('/commande')), 'name'));
        $this->assertCount(2, $this->metaEvents('InitiateCheckout'));
    }

    public function test_two_visitors_with_the_same_cart_are_two_checkouts_for_meta(): void
    {
        $ids = [];

        foreach ([1, 2] as $visitor) {
            // A new browser each time: its own session, cookies and cart.
            $this->flushSession();
            $this->defaultCookies = [];
            $this->unencryptedCookies = [];
            $this->withUnencryptedCookie('kova_consent', 'granted');
            $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
            $this->withCookie(CartManager::COOKIE, Cart::query()->latest('id')->first()->token);
            $ids[] = collect($this->events($this->get('/commande')))->firstWhere('name', 'begin_checkout')['id'];
        }

        // Meta merges events sharing an id: the same product bought by two customers must not count once.
        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertSame($ids, array_column($this->metaEvents('InitiateCheckout'), 'event_id'));
    }

    public function test_a_purchase_is_reported_once_whatever_comes_after_the_order(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->get('/commande');
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();

        // Recorded first, reported after: the amount and the products of the order as saved.
        $browser = collect($this->events($this->get("/commande/{$order->number}/merci")))->where('name', 'purchase');
        $this->assertCount(1, $browser);
        $this->assertSame([$order->total, 'XOF', $this->product->defaultVariant->sku, 2], [
            $browser->first()['params']['value'], $browser->first()['params']['currency'], $browser->first()['params']['items'][0]['item_id'], $browser->first()['params']['items'][0]['quantity'],
        ]);
        $this->assertNotNull($order->refresh()->purchase_reported_at);
        $this->assertNotNull($order->purchase_shown_at);

        // Reloads, the order seen again later, its confirmation, delivery and cash collected: no second purchase.
        $this->assertNotContains('purchase', array_column($this->events($this->get("/commande/{$order->number}/merci")), 'name'));
        $order->update(['status' => OrderStatus::Confirmed]);
        OrderStatusChanged::dispatch($order, OrderStatus::OutForDelivery, OrderStatus::Delivered);
        $order->update(['payment_status' => PaymentStatus::Paid]);
        app(MetaConversions::class)->purchase($order->refresh());
        app(Analytics::class)->purchase($order);

        $server = $this->metaEvents('Purchase');
        $this->assertCount(1, $server);
        $this->assertSame(["purchase-{$order->number}", $order->total, 2, [$this->product->defaultVariant->sku]], [
            $server[0]['event_id'], $server[0]['custom_data']['value'], $server[0]['custom_data']['num_items'], $server[0]['custom_data']['content_ids'],
        ]);
        $this->assertSame($browser->first()['id'], $server[0]['event_id']);
        $this->assertCount(1, $this->metaEvents('CommandeLivree'));
    }

    public function test_the_purchase_survives_a_background_request_between_the_order_and_its_confirmation(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->get('/commande');
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();

        // On a phone, leaving the phone field by touching "Valider ma commande" sends the contact details for the
        // abandoned cart: that request lands between the order and its confirmation page.
        $this->postJson('/panier/contact', ['customer_name' => 'Koffi Yao', 'phone' => '0701020304']);

        $purchase = collect($this->events($this->get("/commande/{$order->number}/merci")))->firstWhere('name', 'purchase');
        $this->assertNotNull($purchase);
        $this->assertSame(["purchase-{$order->number}", $order->total], [$purchase['id'], $purchase['params']['value']]);
    }

    public function test_an_old_order_seen_again_is_not_reported_as_a_new_purchase(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();

        // Placed before its confirmation was ever shown here (e.g. before this version): looked at two days later.
        $this->travel(2)->days();

        $this->assertNotContains('purchase', array_column($this->events($this->get("/commande/{$order->number}/merci")), 'name'));
        $this->assertNull($order->refresh()->purchase_shown_at);
    }

    public function test_an_order_refused_is_not_a_purchase(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);

        // Taken off sale between the cart and the order: refused, nothing recorded, nothing reported.
        $this->product->update(['is_active' => false]);
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);

        $this->assertSame(0, Order::count());
        $this->assertSame([], $this->metaEvents('Purchase'));
        $this->assertNotContains('purchase', array_column($this->events($this->get('/panier')), 'name'));
    }

    public function test_a_delivered_order_is_reported_as_commande_livree(): void
    {
        $this->withUnencryptedCookie('kova_consent', 'granted');
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();

        OrderStatusChanged::dispatch($order, OrderStatus::OutForDelivery, OrderStatus::Delivered);

        $delivered = $this->metaEvents('CommandeLivree');
        $this->assertCount(1, $delivered);
        $this->assertSame(["delivered-{$order->number}", 46500], [$delivered[0]['event_id'], $delivered[0]['custom_data']['value']]);
    }

    public function test_the_catalogue_feed_lists_online_variants_with_the_ids_the_pixel_reports(): void
    {
        Product::factory()->create(['name' => 'Radio hors ligne', 'is_active' => false]);
        $soldOut = Product::factory()->create(['name' => 'Casque épuisé', 'stock' => 0]);

        $response = $this->get('/flux/meta.csv')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $rows = array_map('str_getcsv', explode("\n", trim($response->getContent())));
        $lines = collect(array_slice($rows, 1))->map(fn (array $row) => array_combine($rows[0], $row))->keyBy('id');

        $this->assertSame(2, $lines->count());
        $speaker = $lines[$this->product->defaultVariant->sku];
        $this->assertSame(['Enceinte', 'in stock', '45000 XOF', route('products.show', $this->product)], [$speaker['title'], $speaker['availability'], $speaker['price'], $speaker['link']]);
        $this->assertNotSame('', $speaker['description']);
        $this->assertSame('out of stock', $lines[$soldOut->defaultVariant->sku]['availability']);
    }

    public function test_an_order_placed_without_consent_keeps_nothing_for_meta(): void
    {
        $this->post('/panier/articles', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->post('/commande', [
            'customer_name' => 'Koffi Yao', 'phone' => '0701020304', 'commune_id' => $this->commune->id,
            'district' => 'Riviera 2', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);

        $this->assertNull(Order::sole()->tracking);
        Http::assertNothingSent();
    }

    public function test_search_wishlist_and_newsletter_are_reported(): void
    {
        $this->withCredentials()->withUnencryptedCookie('kova_consent', 'granted');

        $search = collect($this->events($this->get('/boutique?q=enceinte')))->firstWhere('name', 'search');
        $this->assertSame(['enceinte', 1], [$search['params']['search_term'], $search['params']['results']]);
        $this->assertNotContains('search', array_column($this->events($this->get('/boutique?q=enceinte&page=2')), 'name'));

        $wishlist = $this->postJson(route('wishlist.toggle', $this->product))->assertOk()->json('analytics.0');
        $this->assertSame(['add_to_wishlist', 45000], [$wishlist['name'], $wishlist['params']['value']]);
        // Removing it from the favourites reports nothing.
        $this->assertSame([], $this->postJson(route('wishlist.toggle', $this->product))->json('analytics'));

        $lead = $this->postJson('/newsletter', ['email' => 'awa@example.ci'])->assertOk()->json('analytics.0');
        $this->assertSame('generate_lead', $lead['name']);
        // Already subscribed: not a new lead.
        $this->assertSame([], $this->postJson('/newsletter', ['email' => 'awa@example.ci'])->json('analytics'));

        $this->assertSame(['Search', 'AddToWishlist', 'Lead'], array_values(array_diff(array_column($this->metaEvents(), 'event_name'), ['PageView'])));
        $this->assertSame('enceinte', $this->metaEvents('Search')[0]['custom_data']['search_string']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function metaEvents(?string $name = null): array
    {
        return Http::recorded(fn (Request $request) => str_starts_with($request->url(), 'https://graph.facebook.com/'))
            ->map(fn (array $pair) => $pair[0]['data'][0])
            ->filter(fn (array $event) => $name === null || $event['event_name'] === $name)
            ->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function events(TestResponse $response): array
    {
        return $this->config($response)['events'];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(TestResponse $response): array
    {
        preg_match('/window\.kovaAnalytics = (\{.*?\});<\/script>/s', $response->assertOk()->getContent(), $match);

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }
}
