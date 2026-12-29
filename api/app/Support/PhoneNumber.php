<?php

namespace App\Support;

/** Bangladeshi mobile numbers, the only ones SMS is sent to. */
class PhoneNumber
{
    /** The one stored form: +880 then the 10-digit mobile number (1, an operator digit 3-9, eight more). */
    public const PATTERN = '/^\+8801[3-9][0-9]{8}$/';

    /** "01712-345678", "8801712345678" and "+880 1712 345678" all become "+8801712345678"; anything else is null. */
    public static function normalize(string $input): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', trim($input));
        $digits = ltrim($digits, '+');
        if (! ctype_digit($digits)) {
            return null;
        }
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        } else {
            return null;
        }
        $phone = '+880'.$digits;

        return preg_match(self::PATTERN, $phone) ? $phone : null;
    }
}
