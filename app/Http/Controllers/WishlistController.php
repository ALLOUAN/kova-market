<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\Storefront\Analytics;
use App\Services\Storefront\Wishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Mes favoris": the heart of product cards and pages, and the page listing the favourites (visitors included).
 */
class WishlistController extends Controller
{
    public function __construct(private Wishlist $wishlist) {}

    public function index(Request $request): View|RedirectResponse
    {
        // A signed-in customer finds their favourites in the customer area.
        if ($request->user()) {
            return redirect()->route('account.wishlist');
        }

        return view('pages.wishlist', ['products' => $this->wishlist->products()]);
    }

    public function toggle(Request $request, Product $product, Analytics $analytics): JsonResponse|RedirectResponse
    {
        abort_unless($product->isOnSite(), 404);

        $added = $this->wishlist->toggle($product);
        $message = $added ? "« {$product->name} » est dans vos favoris." : "« {$product->name} » est retiré de vos favoris.";

        if ($added) {
            $analytics->addToWishlist($product);
        }

        return $request->expectsJson()
            ? response()->json(['added' => $added, 'count' => $this->wishlist->count(), 'message' => $message, 'analytics' => $analytics->currentEvents()])
            : back()->with('cart_status', $message);
    }
}
