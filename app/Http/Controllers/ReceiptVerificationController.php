<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\Orders\OrderReceipt;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Whether a receipt is genuine: its QR code opens this page with the order number and the verification code printed
 * under it (both can also be typed). A genuine receipt shows the order's essentials as they are now, to compare with
 * the paper; anything else, an unknown order or a wrong code alike, is "non reconnu".
 */
class ReceiptVerificationController extends Controller
{
    public function __invoke(Request $request, OrderReceipt $receipt): View
    {
        $number = strtoupper(trim((string) $request->query('numero')));
        $code = trim((string) $request->query('code'));
        $order = null;
        $checked = $number !== '' && $code !== '';

        if ($checked) {
            $found = Order::query()->where('number', $number)->first();
            $order = $found && $receipt->matches($found, $code) ? $found->loadCount('items') : null;
        }

        return view('pages.receipt-verification', [
            'checked' => $checked,
            'order' => $order,
            'number' => $number,
            'code' => $code,
            // The customer as "Awa K.": enough to recognise the receipt, nothing more to whoever scans it.
            'customer' => $order ? Str::of($order->customer_name)->explode(' ')->filter()->values()
                ->map(fn (string $part, int $index) => $index === 0 ? $part : mb_strtoupper(mb_substr($part, 0, 1)).'.')->implode(' ') : null,
            'paid' => $order && in_array($order->payment_status, [PaymentStatus::Paid, PaymentStatus::Refunded], true),
        ]);
    }
}
