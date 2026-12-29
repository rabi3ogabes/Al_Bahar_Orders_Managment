<?php

namespace App\Domain\Fulfillment\Services;

use DateTimeInterface;

/**
 * The short code shown under the customer's pickup QR, for when the counter cannot scan it: six characters from an alphabet without look-alikes
 * (no 0/O, no 1/I/L), shown as "K7M-4QX".
 *
 * It is derived like the QR token, from the reservation and the second the pass was issued (HMAC-SHA256 with the app key, in its own "pickup-code"
 * domain), so nothing is stored: a new pass (ready again, re-issued) gives a new code, and the code lives exactly as long as its pass. Six characters
 * are 31^6 ≈ 887 million values; PickupService::verify only looks for a code at the staff member's own branch, among the passes that are waiting and
 * not expired, and throttles wrong codes, so it cannot be guessed.
 */
final class PickupCode
{
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public const LENGTH = 6;

    /** The bare code: LENGTH characters of ALPHABET, no dash. */
    public static function derive(string $reservationId, DateTimeInterface $issuedAt, string $key): string
    {
        $raw = hash_hmac('sha256', 'pickup-code|'.$reservationId.'|'.$issuedAt->format('U'), $key, true);
        // The first 56 bits as a non-negative integer (fits PHP's 64-bit int). 2^56 is about 8·10^7 times 31^6, so the remainders are as good as uniform.
        $n = 0;
        foreach (str_split(substr($raw, 0, 7)) as $byte) {
            $n = ($n << 8) | ord($byte);
        }
        $base = strlen(self::ALPHABET);
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[$n % $base];
            $n = intdiv($n, $base);
        }

        return $code;
    }

    /** How the customer sees it: "K7M4QX" → "K7M-4QX". */
    public static function format(string $code): string
    {
        return substr($code, 0, 3).'-'.substr($code, 3);
    }

    /**
     * What was typed at the counter, as a bare code: small or capital letters, with or without spaces and dashes, Arabic-Indic digits too. Null when
     * it is not shaped like a code at all (the full QR payload, or anything shorter or longer), so the caller reads it as a QR payload. A code-shaped
     * entry with a character outside the alphabet (an O for a zero) is still a code: it simply matches no pass.
     */
    public static function normalize(string $typed): ?string
    {
        $typed = strtr($typed, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
        $bare = strtoupper((string) preg_replace('/[\s\x{2010}-\x{2015}\x{2212}\-]+/u', '', $typed));

        return preg_match('/^[A-Z0-9]{'.self::LENGTH.'}$/', $bare) === 1 ? $bare : null;
    }
}
