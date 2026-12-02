<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Cart\CartManager;
use App\Support\OrderShare;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Partager sur WhatsApp": an order written out for WhatsApp, from its row in the list and from its page.
 */
class OrderShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_order_is_shared_on_whatsapp_with_its_details_from_the_list_and_its_page(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $product = Product::factory()->create(['name' => 'Enceinte Bluetooth', 'price' => 25000, 'stock' => 5]);
        $commune = DeliveryZone::create(['name' => 'Zone 1', 'fee' => 1500, 'delay_label' => 'J+1', 'is_active' => true])->communes()->create(['name' => 'Cocody']);

        $this->post('/panier/articles', ['product_id' => $product->id, 'quantity' => 2]);
        $this->withCookie(CartManager::COOKIE, Cart::sole()->token);
        $this->post('/commande', [
            'customer_name' => 'Awa Koné', 'phone' => '0701020304', 'commune_id' => $commune->id,
            'district' => 'Riviera 2', 'landmark' => 'Pharmacie des Lagunes', 'payment_method' => 'paiement_livraison', 'terms' => '1',
        ]);
        $order = Order::sole();

        $message = OrderShare::message($order);
        foreach (["*Commande {$order->number}*", 'Client : Awa Koné', 'Tél : +2250701020304', 'Adresse : Cocody, Riviera 2, repère : Pharmacie des Lagunes', '2 × Enceinte Bluetooth — 50 000 FCFA', 'Livraison : 1 500 FCFA', '*Total : 51 500 FCFA*', 'Paiement : Paiement à la livraison', 'Statut : Reçue'] as $part) {
            // Amounts are written with non-breaking spaces.
            $this->assertStringContainsString($part, str_replace("\u{a0}", ' ', $message));
        }

        // No 4-byte character (emoji): WhatsApp Web and Desktop show them as "�".
        $this->assertDoesNotMatchRegularExpression('/[\x{10000}-\x{10FFFF}]/u', $message);

        $url = 'https://api.whatsapp.com/send?text='.rawurlencode($message);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        Livewire::test(ListOrders::class)->assertTableActionHasUrl('shareWhatsApp', $url, $order);
        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertActionHasUrl('shareWhatsApp', $url);
    }
}
