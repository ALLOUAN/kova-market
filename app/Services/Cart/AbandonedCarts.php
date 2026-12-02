<?php

namespace App\Services\Cart;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Setting;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\WhatsAppLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Abandoned carts (back-office "Paniers abandonnés"): carts still holding articles, left without an order for a
 * while. The person is known by their account or by the contact typed on the order form; the back-office reminds
 * them on WhatsApp with a message it writes itself, and can export them as a Meta advertising audience.
 */
class AbandonedCarts
{
    /** A cart untouched for this long, without order, counts as abandoned. */
    public const DEFAULT_DELAY_MINUTES = 60;

    // No emoji: WhatsApp Web and Desktop show them as "�" in a prefilled message (App\Support\WhatsAppLink).
    public const DEFAULT_MESSAGE = "Bonjour {prenom},\n\nVous avez laissé {articles} dans votre panier KOVA MARKET ({total}).\n\nIls vous attendent encore : finalisez votre commande en un clic ici : {lien}\n\nUne question ? Répondez simplement à ce message, nous sommes là pour vous aider.";

    /** Words of the message replaced for each customer. */
    public const PLACEHOLDERS = [
        '{prenom}' => 'prénom du client',
        '{articles}' => 'articles du panier',
        '{total}' => 'montant du panier',
        '{lien}' => 'lien qui rouvre son panier',
    ];

    /**
     * @return Builder<Cart>
     */
    public function query(): Builder
    {
        return Cart::query()
            ->whereHas('items')
            ->where('updated_at', '<=', now()->subMinutes($this->delayMinutes()))
            ->with(['user', 'items.variant.product', 'items.variant.attributeValues.attribute']);
    }

    public function delayMinutes(): int
    {
        return max(5, (int) Setting::get('carts.abandoned_after', self::DEFAULT_DELAY_MINUTES));
    }

    public function messageTemplate(): string
    {
        return (string) (Setting::get('carts.reminder_message') ?: self::DEFAULT_MESSAGE);
    }

    /**
     * @return array{name: ?string, phone: ?string, email: ?string}
     */
    public function contact(Cart $cart): array
    {
        return [
            'name' => $cart->user?->name ?: $cart->contact_name,
            'phone' => $cart->user?->phone ?: $cart->contact_phone,
            'email' => $cart->user?->email ?: $cart->contact_email,
        ];
    }

    public function value(Cart $cart): int
    {
        return (int) $cart->items->sum(fn (CartItem $item) => $item->variant?->product
            ? $item->variant->product->saleQuantity()->lineTotal($item->variant->currentPrice(), $item->quantity)
            : 0);
    }

    public function articles(Cart $cart): string
    {
        $names = $cart->items->map(fn (CartItem $item) => $item->variant?->product?->name)->filter()->values();

        return match (true) {
            $names->isEmpty() => 'des articles',
            $names->count() === 1 => '« '.$names->first().' »',
            default => '« '.$names->first().' » et '.($names->count() - 1).' autre'.($names->count() > 2 ? 's' : '').' article'.($names->count() > 2 ? 's' : ''),
        };
    }

    /**
     * The reminder written in the back-office, filled for this cart.
     */
    public function message(Cart $cart, ?string $template = null): string
    {
        $name = trim((string) $this->contact($cart)['name']);

        return strtr($template ?? $this->messageTemplate(), [
            '{prenom}' => $name !== '' ? Str::before($name, ' ') : '',
            '{articles}' => $this->articles($cart),
            '{total}' => Money::format($this->value($cart)),
            '{lien}' => $this->resumeUrl($cart),
        ]);
    }

    /**
     * WhatsApp opened on the customer's number with the reminder ready to send; null without a valid number.
     */
    public function whatsappUrl(Cart $cart): ?string
    {
        $phone = PhoneNumber::normalize($this->contact($cart)['phone']);

        return $phone ? WhatsAppLink::to($phone, $this->message($cart)) : null;
    }

    /**
     * Link of the reminder: opens this very cart on the customer's phone.
     */
    public function resumeUrl(Cart $cart): string
    {
        return route('cart.resume', $cart->token);
    }

    public function markReminded(Cart $cart): void
    {
        $cart->timestamps = false;
        $cart->forceFill(['reminded_at' => now(), 'reminders_count' => $cart->reminders_count + 1])->save();
        $cart->timestamps = true;
    }
}
