<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddToCartRequest;
use App\Models\Cart;
use App\Models\Commune;
use App\Models\Coupon;
use App\Services\Cart\CartException;
use App\Services\Cart\CartManager;
use App\Services\Promotions\CouponException;
use App\Services\Storefront\Analytics;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cart page and cart changes (F-040 to F-044). Plain form posts: every change redirects with a message.
 */
class CartController extends Controller
{
    public function __construct(private CartManager $cart) {}

    public function show(): View
    {
        return view('pages.cart', [
            'summary' => $this->cart->summary(),
            'communes' => Commune::deliverable()->with('zone')->get()->groupBy(fn (Commune $commune) => $commune->zone->name),
            'publicCoupons' => Coupon::listed()->get(),
        ]);
    }

    public function store(AddToCartRequest $request, Analytics $analytics): RedirectResponse|JsonResponse
    {
        $variant = $request->variant();

        try {
            $inCart = $this->cart->add($variant, $request->quantity());
        } catch (CartException $exception) {
            return $request->expectsJson()
                ? response()->json(['message' => $exception->getMessage()], 422)
                : back()->with('cart_error', $exception->getMessage());
        }

        $analytics->addToCart($variant, $request->quantity());
        $message = "« {$variant->product->name} » a été ajouté au panier (".$variant->product->saleQuantity()->format($inCart).' au total).';

        // Product cards add without leaving the page (assets/js/cart.js): the header figures and the mini-cart are
        // refreshed from this answer.
        if ($request->expectsJson()) {
            $summary = $this->cart->summary();

            return response()->json([
                'message' => $message,
                'count' => $summary->count(),
                'total' => Money::format($summary->total()),
                'mini_cart' => view('partials.offcanvas.cart', ['cartSummary' => $summary])->render(),
                // "AddToCart" sent at once by the page (window.kovaTrack), not on the next page.
                'analytics' => $analytics->currentEvents(),
            ]);
        }

        // "Acheter maintenant" goes straight to the cart, where the order will be placed (F-015).
        $redirect = $request->boolean('buy_now') ? redirect()->route('cart.show') : back();

        return $redirect
            ->with('cart_status', $message)
            // Product cards ask the next page to slide the mini-cart open (storefront.product_card.cart_action).
            ->with('cart_open', $request->input('open') === 'sidenav');
    }

    public function update(Request $request, string $item): RedirectResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.CartManager::MAX_QUANTITY]]);
        $line = $this->cart->findItemByPublicId($item) ?? abort(404);

        $kept = $this->cart->update($line, (int) $data['quantity']);
        $rules = $line->variant->product->saleQuantity();

        return redirect()->route('cart.show')->with('cart_status', match (true) {
            $kept === 0 => 'L’article a été retiré du panier.',
            $kept < (int) $data['quantity'] && $line->variant->stock < (int) $data['quantity'] => 'Quantité ramenée à '.$rules->format($kept).' : c’est le stock disponible.',
            $kept < (int) $data['quantity'] && $kept === $rules->maximum() => 'Quantité limitée à '.$rules->format($kept).' par commande.',
            $kept !== (int) $data['quantity'] => 'Quantité ajustée à '.$rules->format($kept).' : ce produit se vend par '.$rules->format($rules->step()).'.',
            default => 'Quantité mise à jour.',
        });
    }

    public function destroy(string $item): RedirectResponse
    {
        $this->cart->remove($this->cart->findItemByPublicId($item) ?? abort(404));

        return redirect()->route('cart.show')->with('cart_status', 'L’article a été retiré du panier.');
    }

    public function commune(Request $request): RedirectResponse
    {
        $data = $request->validate(['commune_id' => ['required', 'integer', 'exists:communes,id']]);

        try {
            $this->cart->chooseCommune(Commune::with('zone')->findOrFail($data['commune_id']));
        } catch (CartException $exception) {
            return redirect()->route('cart.show')->with('cart_error', $exception->getMessage());
        }

        return redirect()->route('cart.show');
    }

    /**
     * "Code promo" (F-042): one code per cart, each refusal gives its cause.
     */
    public function applyCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']], [], ['code' => 'code promo']);
        $coupon = Coupon::findByCode($data['code']);

        if (! $coupon) {
            return redirect()->route('cart.show')->withInput()->with('coupon_error', 'Ce code promo n’existe pas.');
        }

        try {
            $this->cart->applyCoupon($coupon);
        } catch (CartException|CouponException $exception) {
            return redirect()->route('cart.show')->withInput()->with('coupon_error', $exception->getMessage());
        }

        return redirect()->route('cart.show')->with('cart_status', "Le code promo {$coupon->code} a été appliqué.");
    }

    public function removeCoupon(): RedirectResponse
    {
        $this->cart->removeCoupon();

        return redirect()->route('cart.show')->with('cart_status', 'Le code promo a été retiré.');
    }

    /**
     * Name, phone and e-mail typed on the order form, sent as they are typed: an abandoned cart can then be
     * reminded on WhatsApp (back-office "Paniers abandonnés").
     */
    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'string', 'max:255'],
        ]);

        $this->cart->rememberContact(
            $data['customer_name'] ?? null,
            PhoneNumber::isValid($data['phone'] ?? null) ? PhoneNumber::normalize($data['phone']) : null,
            filter_var($data['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null,
        );

        return response()->json(['ok' => true]);
    }

    /**
     * The reminder link: a guest cart comes back on this phone; an account's cart after signing in.
     */
    public function resume(string $token): RedirectResponse
    {
        $cart = Cart::query()->where('token', $token)->first();

        if ($cart === null) {
            return redirect()->route('cart.show');
        }

        if ($cart->user_id !== null) {
            if (auth()->id() === $cart->user_id) {
                return redirect()->route('cart.show');
            }

            // Sign-in modal, then back to the cart (Fortify sends to the intended URL).
            redirect()->setIntendedUrl(route('cart.show'));

            return redirect()->route('home', ['connexion' => 1]);
        }

        $this->cart->resume($cart);

        return redirect()->route('cart.show')->with('cart_status', 'Votre panier vous attendait : il ne reste plus qu’à valider la commande.');
    }
}
