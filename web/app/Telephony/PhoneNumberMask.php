<?php

declare(strict_types=1);

namespace App\Telephony;

/**
 * Masks an E.164 number for people without a need to know it (rulebook
 * 04): "+905321234567" becomes "+90 53******67". Same rule as the agent
 * desk (resources/js/lib/phone.ts).
 */
final class PhoneNumberMask
{
    public static function mask(?string $e164): ?string
    {
        if ($e164 === null || preg_match('/^\+[1-9][0-9]{1,14}$/', $e164) !== 1) {
            return null;
        }
        $digits = substr($e164, 1);
        $length = strlen($digits);
        $visibleStart = min(4, $length - 2);
        $masked = '';
        for ($i = 0; $i < $length; $i++) {
            $masked .= ($i < $visibleStart || $i >= $length - 2) ? $digits[$i] : '*';
        }

        return trim('+'.substr($masked, 0, 2).' '.substr($masked, 2));
    }
}
