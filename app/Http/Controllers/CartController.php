<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddToCartRequest;
use App\Models\Cart;
use App\Models\Commune;
use App\Models\Coupon;
use App\Services\Cart\CartException;
use App\Services\Cart\CartManager;
use App\Services\Catalog\ProductOffers;
use App\Services\Promotions\CouponException;
use App\Services\Storefront\Analytics;
use App\Support\InteriorCities;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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
        $bundle = $request->bundle();

        try {
            if ($bundle) {
                $added = $this->cart->addBundle($bundle, (array) $request->validated('bundle_variants', []));
                $message = "Le bundle « {$bundle->title} » a été ajouté au panier ({$added} articles).";
            } else {
                $variant = $request->variant();
                $inCart = $this->cart->add($variant, $request->quantity());
                $analytics->addToCart($variant, $request->quantity());
                $message = "« {$variant->product->name} » a été ajouté au panier (".$variant->product->saleQuantity()->format($inCart).' au total).';
            }
        } catch (CartException $exception) {
            return $request->expectsJson()
                ? response()->json(['message' => $exception->getMessage()], 422)
                : back()->with('cart_error', $exception->getMessage());
        }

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

        // "Acheter maintenant": straight to the order form only for a plain purchase (no offer or promotion, a single
        // product, no variants: ProductOffers::goesThroughCart); otherwise the cart, to choose and check before ordering.
        // No "ajouté au panier" window either way: the article is right there, and the window would be in the way.
        if ($request->boolean('buy_now')) {
            return $bundle || app(ProductOffers::class)->goesThroughCart($request->variant())
                ? redirect()->route('cart.show')
                : redirect()->route('checkout.show');
        }

        return back()
            ->with('cart_status', $message)
            // Product cards ask the next page to slide the mini-cart open (storefront.product_card.cart_action).
            ->with('cart_open', $request->input('open') === 'sidenav');
    }

    public function update(Request $request, string $item): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:'.CartManager::MAX_QUANTITY]]);
        $line = $this->cart->findItemByPublicId($item) ?? abort(404);

        $kept = $this->cart->update($line, (int) $data['quantity']);
        $rules = $line->variant->product->saleQuantity();

        if ($kept === 0) {
            return $this->afterRemoval($request);
        }

        // A quantity changed as asked needs no message (the cart shows it, and a window after every + or − would be in
        // the way); one the shop had to change says why.
        $adjusted = match (true) {
            $kept < (int) $data['quantity'] && $line->variant->stock < (int) $data['quantity'] => 'Quantité ramenée à '.$rules->format($kept).' : c’est le stock disponible.',
            $kept < (int) $data['quantity'] && $kept === $rules->maximum() => 'Quantité limitée à '.$rules->format($kept).' par commande.',
            $kept !== (int) $data['quantity'] => 'Quantité ajustée à '.$rules->format($kept).' : ce produit se vend par '.$rules->format($rules->step()).'.',
            default => null,
        };

        // The order form changes quantities in place (pages.checkout.summary): an answer, not a page.
        if ($request->expectsJson()) {
            return response()->json(['quantity' => $kept, 'message' => $adjusted]);
        }

        return $adjusted ? redirect()->route('cart.show')->with('cart_status', $adjusted) : redirect()->route('cart.show');
    }

    /**
     * The size, colour… of a line chosen in the cart (a product with variants comes here before the order form).
     */
    public function changeVariant(Request $request, string $item): RedirectResponse
    {
        $line = $this->cart->findItemByPublicId($item) ?? abort(404);
        $data = $request->validate(['variant_id' => ['required', 'integer']]);
        $variant = $line->variant->product->variants()->whereKey($data['variant_id'])->first()
            ?? throw ValidationException::withMessages(['variant_id' => 'Option inconnue pour ce produit.']);
        $asked = $line->quantity;

        try {
            $kept = $this->cart->changeVariant($line, $variant);
        } catch (CartException $exception) {
            return redirect()->route('cart.show')->with('cart_error', $exception->getMessage());
        }

        // Fewer in stock for that option: said; otherwise the line shows the change.
        return $kept < $asked
            ? redirect()->route('cart.show')->with('cart_status', 'Quantité ramenée à '.$variant->product->saleQuantity()->format($kept).' : c’est le stock disponible pour cette option.')
            : redirect()->route('cart.show');
    }

    public function destroy(Request $request, string $item): RedirectResponse|JsonResponse
    {
        $this->cart->remove($this->cart->findItemByPublicId($item) ?? abort(404));

        return $this->afterRemoval($request);
    }

    /**
     * After an article is taken out: the cart page while something is left in it; once the cart is empty, the home page,
     * where a window says so once (partials.modals.cart-emptied) and invites to keep shopping. The cart is read again
     * from the database, after the removal.
     */
    private function afterRemoval(Request $request): RedirectResponse|JsonResponse
    {
        if ($this->cart->summary()->isEmpty()) {
            // From the order form: the page itself goes home, where the window is waiting.
            if ($request->expectsJson()) {
                $request->session()->flash('cart_emptied', true);

                return response()->json(['redirect' => route('home')]);
            }

            return redirect()->route('home')->with('cart_emptied', true);
        }

        if ($request->expectsJson()) {
            return response()->json(['removed' => true]);
        }

        // The line is gone from the cart before the customer’s eyes: no window to close before going on.
        return redirect()->route('cart.show');
    }

    public function commune(Request $request): RedirectResponse
    {
        $data = $request->validate(
            ['commune_id' => ['required', 'integer', 'exists:communes,id'], 'destination_city' => ['nullable', 'string', 'max:100']],
            [],
            ['destination_city' => 'ville de destination'],
        );
        $commune = Commune::with('zone')->findOrFail($data['commune_id']);

        try {
            $this->cart->chooseCommune($commune);
        } catch (CartException $exception) {
            return redirect()->route('cart.show')->with('cart_error', $exception->getMessage());
        }

        // "Intérieur": the town typed in the cart waits for the order form; an Abidjan commune forgets it.
        if ($commune->isInterior() && filled($data['destination_city'] ?? null)) {
            $request->session()->put('checkout.destination_city', InteriorCities::normalize($data['destination_city']));
        } elseif (! $commune->isInterior()) {
            $request->session()->forget('checkout.destination_city');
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
