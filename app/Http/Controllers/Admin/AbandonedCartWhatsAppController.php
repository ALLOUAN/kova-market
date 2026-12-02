<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\Cart\AbandonedCarts;
use Illuminate\Http\RedirectResponse;

/**
 * "Relancer sur WhatsApp" (Paniers abandonnés): records the reminder, then opens WhatsApp with the message.
 *
 * A controller, not a closure: in production the routes are cached, and a closure declared on the same line as the
 * one registering it came back from the cache as the wrong one (an error 500 instead of WhatsApp).
 */
class AbandonedCartWhatsAppController extends Controller
{
    public function __invoke(Cart $cart, AbandonedCarts $carts): RedirectResponse
    {
        abort_unless(auth()->user()->can(Permission::ManageOrders->value), 403);

        $url = $carts->whatsappUrl($cart->load('user', 'items.variant.product'));
        abort_if($url === null, 404);

        $carts->markReminded($cart);

        return redirect()->away($url);
    }
}
