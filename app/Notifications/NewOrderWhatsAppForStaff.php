<?php

namespace App\Notifications;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Notifications\Channels\Messaging;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\WhatsApp\WhatsAppMessage;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * New order, on WhatsApp, to the team's numbers (Paramètres › Commandes › Notifications): template
 * "kova_nouvelle_commande_equipe" (config/whatsapp.php).
 */
class NewOrderWhatsAppForStaff extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly Order $order)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return Messaging::whatsappEnabled() ? [WhatsAppChannel::class] : [];
    }

    public function toWhatsApp(object $notifiable): WhatsAppMessage
    {
        $order = $this->order;

        return WhatsAppMessage::template('staff_new_order', [
            $order->number,
            $order->customer_name,
            Money::format($order->total),
            trim($order->commune_name.($order->destination_city ? ' ('.$order->destination_city.')' : '')),
            OrderResource::getUrl('view', ['record' => $order]),
        ]);
    }
}
