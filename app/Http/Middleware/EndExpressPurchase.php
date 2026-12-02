<?php

namespace App\Http\Middleware;

use App\Services\Cart\CartManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An express purchase ("Acheter maintenant", CartManager::startExpress) lives on the order form only: the visitor
 * who opens another page of the store has left it, and the product joins the cart, where nothing is lost.
 *
 * Only full pages count: the order form's own background requests (its summary, the contact kept, a quantity
 * changed) and the browser's prefetches leave it as it is.
 */
class EndExpressPurchase
{
    private const KEPT_ON = ['admin', 'admin/*', 'livreur', 'livreur/*', 'api/*', 'paiement/*', 'webhooks/*', 'up'];

    public function __construct(private CartManager $cart) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->leavesTheOrderForm($request) && $this->cart->inExpress()) {
            $this->cart->endExpress();
        }

        return $next($request);
    }

    private function leavesTheOrderForm(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->hasSession()
            && ! $request->routeIs('checkout.*')
            && ! $request->is(...self::KEPT_ON)
            && ! $request->ajax()
            && ! $request->expectsJson()
            && ! in_array('prefetch', [$request->header('Sec-Purpose'), $request->header('Purpose')], true);
    }
}
