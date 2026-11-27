<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Who of the team hears of each new order beyond the back-office: the WhatsApp numbers typed in
 * Paramètres › Commandes › Notifications.
 */
final class OrderAlerts
{
    /**
     * Valid numbers, international form, each once.
     *
     * @return list<string>
     */
    public static function whatsappNumbers(): array
    {
        $typed = json_decode((string) Setting::get('notifications.staff_whatsapp'), true);

        return array_values(array_unique(array_filter(array_map(PhoneNumber::normalize(...), is_array($typed) ? $typed : []))));
    }
}
