<?php

namespace App\Support;

/**
 * A WhatsApp link with a message ready to send, from the back-office (order shared, abandoned cart reminded).
 *
 * api.whatsapp.com/send rather than wa.me, whose redirect spoils accented text on some computers; and no emoji:
 * WhatsApp Web and Desktop show the 4-byte characters of a prefilled message as "�".
 */
class WhatsAppLink
{
    /** @param  string|null  $phone  the recipient (any format), or none to pick one in WhatsApp */
    public static function to(?string $phone, string $text): string
    {
        $query = array_filter([
            'phone' => $phone ? preg_replace('/\D/', '', $phone) : null,
            'text' => self::clean($text),
        ], fn (?string $value) => $value !== null && $value !== '');

        return 'https://api.whatsapp.com/send?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** The text without the characters WhatsApp would show as "�" (emoji), spaces left behind tidied. */
    public static function clean(string $text): string
    {
        $text = preg_replace('/[\x{10000}-\x{10FFFF}\x{FE0F}\x{200D}]/u', '', $text);

        return preg_replace(['/[ \t]+$/m', '/ {2,}/'], ['', ' '], $text);
    }
}
