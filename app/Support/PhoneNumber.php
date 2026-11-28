<?php

namespace App\Support;

/**
 * Normalise phone numbers typed by people into the international digits
 * format used by WhatsApp ("5511987654321"). Brazilian numbers may be
 * typed with or without the country code; other countries must include
 * it ("+351 912 345 678").
 */
final class PhoneNumber
{
    public static function toWhatsApp(?string $input): ?string
    {
        if ($input === null || trim($input) === '') {
            return null;
        }

        $hasPlus = str_starts_with(trim($input), '+');
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        // Drop a trunk/carrier prefix such as "0 11 ..." or "0 15 11 ...".
        if (! $hasPlus && str_starts_with($digits, '0')) {
            $digits = ltrim($digits, '0');
        }

        if (! $hasPlus && (strlen($digits) === 10 || strlen($digits) === 11)) {
            // Brazilian DDD + number (landline 8 digits, mobile 9 digits).
            $digits = '55'.$digits;
        }

        if (str_starts_with($digits, '55') && ! in_array(strlen($digits), [12, 13], true)) {
            return null;
        }

        return strlen($digits) >= 10 && strlen($digits) <= 15 ? $digits : null;
    }

    /**
     * A wa.me click-to-chat link, optionally with a prefilled message.
     */
    public static function whatsAppLink(?string $input, ?string $message = null): ?string
    {
        $digits = self::toWhatsApp($input);

        if ($digits === null) {
            return null;
        }

        return 'https://wa.me/'.$digits.($message !== null ? '?text='.rawurlencode($message) : '');
    }
}
