<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Events\OrderPlaced;
use App\Filament\Pages\Settings;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\NewOrderWhatsAppForStaff;
use App\Services\Push\Vapid;
use App\Services\WhatsApp\WhatsAppMessage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The team hears of every new order: sound in the open back-office, notifications on their phones and computers
 * (Web Push), WhatsApp to the numbers set in Paramètres (besides the e-mail and the bell).
 */
class OrderAlertsTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->manager = User::factory()->staff(Role::Manager)->create();
        $keys = Vapid::generate();
        config(['services.webpush.public_key' => $keys['public'], 'services.webpush.private_key' => $keys['private'], 'services.webpush.subject' => 'mailto:test@kova.test']);
    }

    public function test_a_new_order_wakes_the_teams_devices_with_a_signed_push_and_forgets_dead_ones(): void
    {
        Http::fake([self::ENDPOINT => Http::response('', 201), 'https://updates.push.services.mozilla.com/*' => Http::response('', 410)]);
        PushSubscription::create(['user_id' => $this->manager->id, 'endpoint' => self::ENDPOINT, 'endpoint_hash' => PushSubscription::hashOf(self::ENDPOINT)]);
        $gone = 'https://updates.push.services.mozilla.com/wpush/v2/old';
        PushSubscription::create(['user_id' => $this->manager->id, 'endpoint' => $gone, 'endpoint_hash' => PushSubscription::hashOf($gone)]);

        OrderPlaced::dispatch($this->order());

        Http::assertSent(function (Request $request) {
            if ($request->url() !== self::ENDPOINT) {
                return false;
            }
            [$scheme, $token] = explode(' ', $request->header('Authorization')[0], 2);
            preg_match('/^t=([^,]+), k=(.+)$/', $token, $parts);
            [$header, $claims, $signature] = explode('.', $parts[1]);
            $claims = json_decode(base64_decode(strtr($claims, '-_', '+/')), true);

            return $scheme === 'vapid' && $parts[2] === config('services.webpush.public_key')
                && json_decode(base64_decode(strtr($header, '-_', '+/')), true)['alg'] === 'ES256'
                && $claims['aud'] === 'https://fcm.googleapis.com' && $claims['sub'] === 'mailto:test@kova.test'
                && strlen(base64_decode(strtr($signature, '-_', '+/').'==')) === 64
                && $request->header('Urgency')[0] === 'high';
        });
        $this->assertSame(1, PushSubscription::count());
        $this->assertNotNull(PushSubscription::sole()->last_used_at);
    }

    public function test_the_vapid_signature_is_valid(): void
    {
        $authorization = Vapid::authorization(self::ENDPOINT, config('services.webpush.public_key'), config('services.webpush.private_key'), 'mailto:test@kova.test');
        preg_match('/t=([^.]+)\.([^.]+)\.([^,]+),/', $authorization, $parts);
        $raw = base64_decode(strtr($parts[3], '-_', '+/').'==');

        // Back to DER, checked with the public half of the private key.
        $integer = fn (string $bytes) => "\x02".chr(strlen($bytes = (ord($bytes[0]) > 0x7F ? "\0" : '').ltrim($bytes, "\0") ?: "\0")).$bytes;
        $sequence = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));
        $der = "\x30".chr(strlen($sequence)).$sequence;
        $public = openssl_pkey_get_details(openssl_pkey_get_private(base64_decode(config('services.webpush.private_key'))))['key'];

        $this->assertSame(1, openssl_verify("{$parts[1]}.{$parts[2]}", $der, $public, OPENSSL_ALGO_SHA256));
    }

    public function test_the_team_numbers_get_a_whatsapp_message(): void
    {
        Notification::fake();
        Setting::store(['notifications.staff_whatsapp' => json_encode(['07 01 02 03 04', '+2250505050505', 'pas un numéro'])]);
        $order = $this->order();

        OrderPlaced::dispatch($order);

        Notification::assertSentOnDemand(NewOrderWhatsAppForStaff::class, function (NewOrderWhatsAppForStaff $notification, array $channels, AnonymousNotifiable $notifiable) use ($order) {
            $message = $notification->toWhatsApp($notifiable);

            return $notifiable->routes['whatsapp'] === '+2250701020304'
                && $message instanceof WhatsAppMessage
                && str_contains($message->text(), $order->number)
                && str_contains($message->text(), 'Awa Koné')
                && str_contains($message->text(), "45\u{00A0}000\u{00A0}FCFA");
        });
        Notification::assertSentOnDemandTimes(NewOrderWhatsAppForStaff::class, 2);
    }

    public function test_the_numbers_are_set_in_the_settings(): void
    {
        $this->actingAs(User::factory()->staff(Role::SuperAdmin)->create());

        Livewire::test(Settings::class)
            ->fillForm(['notifications.staff_whatsapp' => ['07 01 02 03 04']])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(['+2250701020304'], json_decode(Setting::get('notifications.staff_whatsapp'), true));

        Livewire::test(Settings::class)
            ->fillForm(['notifications.staff_whatsapp' => ['12345']])
            ->call('save')
            ->assertHasFormErrors();
    }

    public function test_the_open_back_office_learns_of_new_orders_and_the_service_worker_of_the_latest(): void
    {
        $first = $this->order();
        $this->actingAs($this->manager);

        $page = $this->get('/admin')->assertOk();
        $page->assertSee('window.kovaAlerts', false)->assertSee('kova-alerts.js', false)->assertSee('app.webmanifest', false)->assertSee('data-kova-push', false);

        $this->getJson(route('admin.alerts.orders', ['apres' => $first->id]))->assertOk()->assertJson(['latest' => $first->id, 'orders' => []]);
        $second = $this->order(2);
        $this->getJson(route('admin.alerts.orders', ['apres' => $first->id]))->assertOk()
            ->assertJsonPath('latest', $second->id)
            ->assertJsonPath('orders.0.number', $second->number)
            ->assertJsonPath('orders.0.title', "🛒 Nouvelle commande {$second->number}");

        $this->getJson(route('admin.alerts.latest'))->assertOk()->assertJsonPath('number', $second->number);
        $this->get(route('admin.alerts.service-worker'))->assertOk()->assertHeader('Content-Type', 'application/javascript')->assertSee('showNotification', false);

        // A customer learns nothing.
        $this->actingAs(User::factory()->create());
        $this->getJson(route('admin.alerts.orders'))->assertForbidden();
        $this->getJson(route('admin.alerts.latest'))->assertOk()->assertExactJson([]);
    }

    public function test_a_device_subscribes_tests_and_unsubscribes(): void
    {
        Http::fake([self::ENDPOINT => Http::response('', 201)]);
        $this->actingAs($this->manager);

        $this->postJson(route('admin.alerts.subscribe'), ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'BKey', 'auth' => 'secret']])->assertOk();
        $this->postJson(route('admin.alerts.subscribe'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(1, PushSubscription::count());

        $this->postJson(route('admin.alerts.test'))->assertOk()->assertJson(['devices' => 1]);

        $this->deleteJson(route('admin.alerts.unsubscribe'), ['endpoint' => self::ENDPOINT])->assertOk();
        $this->assertSame(0, PushSubscription::count());

        // A picker does not receive the order notifications on a device.
        $this->actingAs(User::factory()->staff(Role::Picker)->create());
        $this->postJson(route('admin.alerts.subscribe'), ['endpoint' => self::ENDPOINT])->assertForbidden();
    }

    private function order(int $number = 1): Order
    {
        return Order::create([
            'number' => sprintf('KM-261120-%04d', $number), 'status' => OrderStatus::Received, 'payment_method' => PaymentMethod::CashOnDelivery,
            'payment_status' => PaymentStatus::Pending, 'customer_name' => 'Awa Koné', 'phone' => '+2250701020304',
            'commune_name' => 'Cocody', 'zone_name' => 'Zone 1', 'district' => 'Riviera',
            'subtotal' => 45000, 'shipping_fee' => 0, 'total' => 45000, 'terms_accepted_at' => now(),
        ]);
    }
}
