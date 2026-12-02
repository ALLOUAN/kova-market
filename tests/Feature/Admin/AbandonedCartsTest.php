<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Filament\Resources\AbandonedCarts\Pages\ListAbandonedCarts;
use App\Models\Cart;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Cart\CartManager;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Paniers abandonnés": carts left without an order, reminded on WhatsApp with a message written in the back-office.
 */
class AbandonedCartsTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->product = Product::factory()->create(['name' => 'Enceinte', 'price' => 40000, 'stock' => 10]);
    }

    public function test_the_contact_typed_on_the_order_form_is_kept_with_the_cart(): void
    {
        $token = $this->guestCart()->token;

        // Sent by fetch() from the order form, with the visitor's cookies.
        $this->withCookie(CartManager::COOKIE, $token)
            ->withCredentials()
            ->postJson(route('cart.contact'), ['customer_name' => 'Awa Koné', 'phone' => '07 01 02 03 04', 'email' => 'pas-un-mail'])
            ->assertOk();

        $cart = Cart::firstWhere('token', $token);
        $this->assertSame(['Awa Koné', '+2250701020304', null], [$cart->contact_name, $cart->contact_phone, $cart->contact_email]);
        $this->assertNotNull($cart->checkout_started_at);
    }

    public function test_a_cart_left_long_enough_is_listed_and_reminded_on_whatsapp_with_the_written_message(): void
    {
        $abandoned = $this->guestCart(['contact_name' => 'Awa Koné', 'contact_phone' => '+2250701020304']);
        $recent = $this->guestCart(['contact_name' => 'Yao Koffi', 'contact_phone' => '+2250505050505'], minutesAgo: 10);
        $this->actingAs(User::factory()->staff(Role::Manager)->create());

        Livewire::test(ListAbandonedCarts::class)
            ->assertCanSeeTableRecords([$abandoned])
            ->assertCanNotSeeTableRecords([$recent])
            ->callAction('message', ['message' => 'Coucou {prenom} 👋 vos {articles} ({total}) : {lien}', 'delay' => 30]);

        $this->assertSame('30', Setting::get('carts.abandoned_after'));

        $response = $this->get(route('filament.admin.abandoned-carts.whatsapp', $abandoned));

        $expected = 'Coucou Awa vos « Enceinte » (80'."\u{00A0}".'000'."\u{00A0}".'FCFA) : '.route('cart.resume', $abandoned->token);
        // The emoji is taken out: WhatsApp on a computer would show "�".
        $response->assertRedirect('https://api.whatsapp.com/send?phone=2250701020304&text='.rawurlencode($expected));
        $this->assertSame(1, $abandoned->fresh()->reminders_count);
        $this->assertNotNull($abandoned->fresh()->reminded_at);
    }

    public function test_the_reminder_link_gives_the_guest_cart_back_and_a_picker_cannot_remind(): void
    {
        $cart = $this->guestCart(['contact_phone' => '+2250701020304']);

        $this->get(route('cart.resume', $cart->token))
            ->assertRedirect(route('cart.show'))
            ->assertCookie(CartManager::COOKIE, $cart->token);

        $this->actingAs(User::factory()->staff(Role::Picker)->create())
            ->get(route('filament.admin.abandoned-carts.whatsapp', $cart))
            ->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function guestCart(array $attributes = [], int $minutesAgo = 120): Cart
    {
        $cart = Cart::create(['token' => fake()->uuid(), 'expires_at' => now()->addDays(30), ...$attributes]);
        $cart->items()->create(['product_variant_id' => $this->product->defaultVariant->id, 'quantity' => 2]);
        Cart::whereKey($cart->getKey())->update(['updated_at' => now()->subMinutes($minutesAgo)]);

        return $cart->fresh();
    }
}
