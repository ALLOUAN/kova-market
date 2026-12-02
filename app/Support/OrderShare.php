<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;

/**
 * "Partager sur WhatsApp" of the back-office: the order written out as a WhatsApp message (customer, address,
 * articles, amounts, payment, status), opened in WhatsApp with no recipient so that the team picks one (a courier,
 * a colleague, a supplier...).
 */
class OrderShare
{
    public static function message(Order $order): string
    {
        $order->loadMissing('items');

        $place = collect([
            trim($order->commune_name.($order->destination_city ? ' ('.$order->destination_city.')' : '')),
            $order->district,
            $order->landmark ? 'repère : '.$order->landmark : null,
        ])->filter()->implode(', ');

        $lines = [
            "*Commande {$order->number}*",
            'Passée le '.$order->created_at->format('d/m/Y à H\hi'),
            '',
            // Plain labels, no emoji: 4-byte characters come out as "�" in WhatsApp Web and Desktop.
            "Client : {$order->customer_name}",
            // Without spaces, so that WhatsApp makes the whole number clickable.
            'Tél : '.(PhoneNumber::normalize($order->phone) ?? $order->phone),
            "Adresse : {$place}",
            '',
            '*Articles*',
            ...$order->items->map(fn (OrderItem $item) => '• '.$item->quantityLabel().' × '.$item->product_name
                .($item->variant_label ? " ({$item->variant_label})" : '')
                .' — '.Money::format($item->line_total)),
            '',
            'Sous-total : '.Money::format($order->subtotal),
        ];

        if ($order->discount > 0) {
            $lines[] = 'Remise : −'.Money::format($order->discount);
        }

        array_push(
            $lines,
            'Livraison : '.($order->shipping_fee > 0 ? Money::format($order->shipping_fee) : 'offerte'),
            '*Total : '.Money::format($order->total).'*',
            '',
            'Paiement : '.$order->payment_method->getLabel().' — '.$order->payment_status->getLabel(),
            'Statut : '.$order->status->getLabel(),
        );

        if ($order->delivery_date) {
            $lines[] = 'Livraison prévue le '.$order->delivery_date->format('d/m/Y');
        }

        return implode("\n", $lines);
    }

    /** WhatsApp (app or web) with the message ready, the recipient chosen there. */
    public static function url(Order $order): string
    {
        return WhatsAppLink::to(null, self::message($order));
    }
}
