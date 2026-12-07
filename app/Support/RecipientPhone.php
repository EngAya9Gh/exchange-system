<?php

declare(strict_types=1);

namespace App\Support;

/**
 * «هاتف المستفيد» of a Vodafone Cash transfer (2026-12-07): exactly 11 digits, as a local number is written
 * (01012345678). The same number typed another common way is kept in that form:
 *  - Arabic/Persian digits, spaces, dashes: ٠١٠ ١٢٣٤ ٥٦٧٨ → 01012345678
 *  - with the country code: +20 101 234 5678 / 0020… / +20 0101… → 01012345678 (Türkiye +90 5… → 05…)
 * Anything else stays as typed, so a wrong count is refused instead of silently changed.
 */
final class RecipientPhone
{
    public const DIGITS = 11;

    /** The validation rule after normalize(): 11 digits, nothing else */
    public const RULE = 'regex:/^[0-9]{11}$/';

    public static function normalize(?string $phone): string
    {
        $phone = strtr(trim((string) $phone), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        // Only separators are removed; a letter or other sign stays and the number is refused
        $digits = preg_replace('/[\s\-\.\(\)\x{200E}\x{200F}\x{2066}-\x{2069}]+/u', '', $phone);
        if (!preg_match('/^\+?[0-9]+$/', $digits)) {
            return $phone;
        }

        // Egypt 20 + 1XXXXXXXXX, Türkiye 90 + 5XXXXXXXXX (also with the extra 0 after the code)
        $countryCode = '/^(?:200?(?=1[0-9]{9}$)|900?(?=5[0-9]{9}$))/';

        if (preg_match('/^(\+|00)/', $digits)) {
            // Written with + or 00: kept only when it is one of these; otherwise the "+…" stays and is refused
            $local = preg_replace($countryCode, '0', preg_replace('/^(\+|00)/', '', $digits), 1, $replaced);

            return $replaced ? $local : $digits;
        }

        return preg_replace($countryCode, '0', $digits);
    }
}
