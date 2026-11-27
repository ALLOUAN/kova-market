<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Filament\Resources\Orders\OrderResource;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PushSubscription;
use App\Services\Push\WebPush;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * New-order alerts of the back-office:
 *  - the open back-office asks every 15 s what came in (sound + window, assets/admin/kova-alerts.js);
 *  - the team's phones and computers receive a push (App\Services\Push\WebPush), whose service worker asks
 *    here what to show;
 *  - the devices that subscribe to those pushes, and the test push.
 */
class OrderAlertController extends Controller
{
    /**
     * The orders that came in after the one the page knows of (at most 5, the newest first).
     */
    public function orders(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can(Permission::ViewOrders->value), 403);

        $after = $request->integer('apres');
        $orders = Order::query()->where('id', '>', $after)->latest('id')->limit(5)->get();

        return response()->json([
            'latest' => (int) ($orders->first()?->id ?? max($after, (int) Order::query()->max('id'))),
            'orders' => $orders->map(fn (Order $order) => $this->describe($order))->values(),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * What a push shows: the latest order (the push itself carries nothing).
     */
    public function latest(Request $request): JsonResponse
    {
        $order = $request->user()?->can(Permission::ViewOrders->value) ? Order::query()->latest('id')->first() : null;

        return response()->json($order ? $this->describe($order) : null)->header('Cache-Control', 'no-store');
    }

    public function subscribe(Request $request): JsonResponse
    {
        abort_unless($request->user()?->can(Permission::ManageOrders->value), 403);

        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['nullable', 'string', 'max:255'],
            'keys.auth' => ['nullable', 'string', 'max:255'],
        ]);

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashOf($data['endpoint'])],
            [
                'user_id' => $request->user()->getKey(),
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'] ?? null,
                'auth_token' => $data['keys']['auth'] ?? null,
                'device' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['subscribed' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');

        PushSubscription::query()
            ->where('user_id', $request->user()?->getKey())
            ->where('endpoint_hash', PushSubscription::hashOf($endpoint))
            ->delete();

        return response()->json(['subscribed' => false]);
    }

    /**
     * "Tester" in the user menu: a push to the member's own devices.
     */
    public function test(Request $request, WebPush $push): JsonResponse
    {
        abort_unless($request->user()?->can(Permission::ManageOrders->value), 403);

        return response()->json(['devices' => $push->toUsers([$request->user()], 'test')]);
    }

    public function serviceWorker(): Response
    {
        return response(view('filament.push.service-worker')->render(), headers: [
            'Content-Type' => 'application/javascript',
            'Service-Worker-Allowed' => '/admin/',
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * The back-office as an app (needed on iPhone to receive notifications: added to the home screen).
     */
    public function manifest(): JsonResponse
    {
        return response()->json([
            'name' => config('storefront.name').' Admin',
            'short_name' => 'KOVA Admin',
            'lang' => 'fr',
            'start_url' => '/admin',
            'scope' => '/admin/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#021732',
            'icons' => [
                ['src' => asset('assets/images/courier/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => asset('assets/images/courier/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Order $order): array
    {
        $place = trim($order->commune_name.($order->destination_city ? ' ('.$order->destination_city.')' : ''));

        return [
            'id' => $order->id,
            'number' => $order->number,
            'title' => "🛒 Nouvelle commande {$order->number}",
            'body' => $order->customer_name.' · '.Money::format($order->total).($place !== '' ? ' · '.$place : ''),
            'url' => OrderResource::getUrl('view', ['record' => $order]),
        ];
    }
}
