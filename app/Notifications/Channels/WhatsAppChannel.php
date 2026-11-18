<?php

namespace App\Notifications\Channels;

use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppGateway;
use Illuminate\Notifications\Notification;

/**
 * "whatsapp" notification channel: the notification's toWhatsApp() template message goes to the notifiable's phone
 * number — its "whatsapp" route, else the phone route used by SMS.
 */
class WhatsAppChannel
{
    public function __construct(private WhatsAppGateway $gateway) {}

    public function send(object $notifiable, Notification $notification): void
    {
        $phone = $notifiable->routeNotificationFor('whatsapp', $notification) ?: $notifiable->routeNotificationFor('sms', $notification);

        if (blank($phone) || ! method_exists($notification, 'toWhatsApp')) {
            return;
        }

        try {
            $this->gateway->send($phone, $notification->toWhatsApp($notifiable));
        } catch (WhatsAppException $exception) {
            // Queued, the refusal fails the job so that the queue tries again. Sent on the spot (queue "sync", as in
            // local), there is no second try: the refusal is logged and the action that sent it (confirming an
            // order...) goes on instead of ending in an error page.
            if (config('queue.default') !== 'sync') {
                throw $exception;
            }

            report($exception);
        }
    }
}
