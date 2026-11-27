<?php

namespace App\Listeners;

use App\Enums\Permission;
use App\Events\OrderPlaced;
use App\Filament\Resources\Orders\OrderResource;
use App\Notifications\NewOrderForStaff;
use App\Notifications\NewOrderWhatsAppForStaff;
use App\Notifications\OrderUpdateForCustomer;
use App\Services\Push\WebPush;
use App\Support\Money;
use App\Support\OrderAlerts;
use App\Support\StaffRecipients;
use Filament\Actions\Action;
use Filament\Notifications\Notification as BackOfficeAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * New order (F-130): SMS + e-mail to the customer; to the staff handling orders, an e-mail, the back-office bell,
 * a notification on their phones and computers (Web Push) and WhatsApp to the team numbers of Paramètres.
 */
class NotifyOrderPlaced implements ShouldQueue
{
    public function handle(OrderPlaced $event): void
    {
        $order = $event->order;

        Notification::send(OrderUpdateForCustomer::recipientOf($order), new OrderUpdateForCustomer($order, OrderUpdateForCustomer::PLACED));

        $staff = StaffRecipients::with(Permission::ManageOrders);

        Notification::send($staff, new NewOrderForStaff($order));

        BackOfficeAlert::make()
            ->title("Nouvelle commande {$order->number}")
            ->body("{$order->customer_name} · ".Money::format($order->total)." · {$order->commune_name}")
            ->icon('heroicon-o-shopping-cart')
            ->actions([Action::make('open')->label('Ouvrir')->url(OrderResource::getUrl('view', ['record' => $order]))])
            ->sendToDatabase($staff);

        // On the team's phones and computers (Web Push), and on WhatsApp to the numbers set in Paramètres.
        app(WebPush::class)->toUsers($staff);

        foreach (OrderAlerts::whatsappNumbers() as $phone) {
            Notification::route('whatsapp', $phone)->notify(new NewOrderWhatsAppForStaff($order));
        }
    }
}
