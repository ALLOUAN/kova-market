<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Http\Requests\PlaceOrderRequest;
use App\Models\Commune;
use App\Models\Order;
use App\Services\Cart\CartManager;
use App\Services\Checkout\CheckoutException;
use App\Services\Checkout\PlaceOrder;
use App\Services\Orders\CustomerProgress;
use App\Services\Payments\CinetPayException;
use App\Services\Payments\OnlinePayments;
use App\Services\Storefront\Analytics;
use App\Services\Storefront\MetaConversions;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * One-page checkout (F-050) and order confirmation.
 */
class CheckoutController extends Controller
{
    /** Session key listing the orders this visitor placed, so a guest can see its confirmation page. */
    public const PLACED = 'placed_orders';

    public function __construct(private CartManager $cart) {}

    /**
     * "Votre commande" drawn again after a quantity changed on the order form (pages.checkout.summary), so that the
     * details already typed in the form stay.
     */
    public function summary(): Response
    {
        return response(view('pages.checkout.summary', ['summary' => $this->cart->summary()])->render())
            ->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, Analytics $analytics): Response|RedirectResponse
    {
        $summary = $this->cart->summary();

        if ($summary->count() === 0) {
            return redirect()->route('cart.show')->with('cart_error', 'Votre panier est vide ou ses articles ne sont plus disponibles.');
        }

        // A guest who signs in from this page (optional) comes back to it, the cart joined to the account.
        if (! $request->user()) {
            $request->session()->put('url.intended', route('checkout.show'));
        }

        // A code that no longer applies is settled in the cart, where its cause is shown.
        if ($summary->couponIssue) {
            return redirect()->route('cart.show')->with('cart_error', "Le code promo {$summary->coupon->code} ne s’applique plus : retirez-le ou complétez votre panier pour commander.");
        }

        // Below the minimum order of the chosen zone the order would be refused: the cart says how much is missing.
        if ($summary->missingForMinimum()) {
            return redirect()->route('cart.show');
        }

        $analytics->beginCheckout($summary);

        $user = $request->user();
        $addresses = $user?->addresses()->with('commune')->get() ?? collect();
        $default = $addresses->firstWhere('is_default', true);
        $sameAddress = $summary->commune === null || $summary->commune->id === $default?->commune_id;

        // Never shown again from the browser's memory (back button): the order as it stands now, with its current
        // lines, so that − / + always act on them.
        return response()->view('pages.checkout', [
            'summary' => $summary,
            'communes' => Commune::deliverable()->with('zone')->get()->groupBy(fn (Commune $commune) => $commune->zone->name),
            'paymentMethods' => PaymentMethod::available(),
            'addresses' => $addresses,
            // Default address first (F-071), then the account, then the commune chosen in the cart.
            'defaults' => [
                'customer_name' => $default?->recipient_name ?? $user?->name,
                'phone' => ($default?->phone ?? $user?->phone) ? PhoneNumber::format($default?->phone ?? $user->phone) : null,
                'email' => $user?->email,
                // The destination chosen in the cart wins (its fee is the one shown there); the default address
                // gives its district and landmark only when it is in that same place.
                'commune_id' => $summary->commune?->id ?? $default?->commune_id,
                // The town typed in the cart ("Intérieur"), else the default address's.
                'destination_city' => ($summary->commune?->isInterior() ? session('checkout.destination_city') : null) ?? ($sameAddress ? $default?->city : null),
                'district' => $sameAddress ? $default?->district : null,
                'landmark' => $sameAddress ? $default?->landmark : null,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(PlaceOrderRequest $request, PlaceOrder $placeOrder, Analytics $analytics, MetaConversions $conversions, OnlinePayments $payments): RedirectResponse|Response
    {
        $cart = $this->cart->current();

        if (! $cart) {
            return redirect()->route('cart.show')->with('cart_error', 'Votre panier est vide.');
        }

        try {
            $order = $placeOrder->handle($cart, $request->details(), $request->user());
        } catch (CheckoutException $exception) {
            return redirect()->route('cart.show')->with('cart_error', $exception->getMessage());
        }

        if ($request->boolean('save_address')) {
            $request->user()?->saveAddressFromOrder($order);
        }

        // An express purchase is over: the visitor's own cart, left aside, is theirs again as it was.
        $this->cart->endExpress(keep: false);

        $request->session()->push(self::PLACED, $order->number);
        // The next cart, even the same products again, is a new checkout.
        $request->session()->forget(Analytics::CHECKOUT_KEY);

        // Kept for Meta's Conversions API, which reports the sale even if CinetPay alone confirms it (consent only).
        if ($tracking = $conversions->context($request)) {
            $order->forceFill(['tracking' => $tracking])->saveQuietly();
        }

        // The order is recorded: that is the purchase for Meta, whatever the payment method (once per order, see
        // Order::claimPurchaseReport(); the payment confirmed later reports nothing more).
        $order->load('items');
        $conversions->purchase($order);

        // Paid online: on to CinetPay's page, through a short page where the pixel reports the purchase first.
        if ($order->payment_method->isOnline()) {
            $analytics->addPaymentInfo($order);

            try {
                $paymentUrl = $payments->start($order)->payment_url;
            } catch (CinetPayException $exception) {
                // The confirmation page reports the purchase.
                return redirect()->route('checkout.confirmation', $order)->with('payment_error', $exception->getMessage());
            }

            if ($analytics->purchaseOnThisPage($order)) {
                return response()->view('pages.payment-redirect', ['order' => $order, 'paymentUrl' => $paymentUrl]);
            }

            return redirect()->away($paymentUrl);
        }

        // Reported once, by the confirmation page that follows (a reload does not count it again).
        return redirect()->route('checkout.confirmation', $order);
    }

    public function confirmation(Request $request, Order $order, CustomerProgress $progress, Analytics $analytics): View
    {
        abort_unless(self::isVisibleTo($request, $order), 404);

        // The sale, the first time its confirmation is shown (unless the page before CinetPay already reported it).
        $analytics->purchase($order);

        // A payment under way is checked with CinetPay on each (self-refreshing) visit, the notification may be late.
        if ($order->awaitsOnlinePayment() && $attempt = $order->payments()->whereIn('status', [TransactionStatus::Initiated, TransactionStatus::Pending])->first()) {
            try {
                app(OnlinePayments::class)->synchronize($attempt, 'confirmation');
                $order->refresh();
            } catch (CinetPayException) {
                // CinetPay does not answer now: the page keeps waiting.
            }
        }

        return view('pages.order-confirmation', [
            'order' => $order->load('items'),
            'paymentTimeout' => app(OnlinePayments::class)->timeoutMinutes(),
            'progress' => $progress->steps($order),
            'progressSettled' => $progress->isSettled($order),
        ]);
    }

    /**
     * Steps of the order as they stand now, polled by the confirmation page: they move as the store confirms,
     * the picker prepares and the courier takes, leaves and delivers. X-Order-Status lets the page reload itself
     * when the order gets cancelled.
     */
    public function progress(Request $request, Order $order, CustomerProgress $progress): Response
    {
        abort_unless(self::isVisibleTo($request, $order), 404);

        return response()
            ->view('partials.order-progress', ['steps' => $progress->steps($order)])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Order-Status', $order->status->value)
            ->header('X-Order-Settled', $progress->isSettled($order) ? '1' : '0');
    }

    /**
     * Only the visitor who placed the order (in this session) or its account sees its confirmation and pays it.
     */
    public static function isVisibleTo(Request $request, Order $order): bool
    {
        return in_array($order->number, $request->session()->get(self::PLACED, []), true)
            || ($order->user_id !== null && $order->user_id === $request->user()?->getKey());
    }
}
