<?php

namespace App\Domain\Payments\Gateways;

/**
 * Reads the amount SADAD says it charged and compares it with what we expected, without ever throwing.
 *
 * SADAD names and formats the amount differently by channel (`txnAmount` in the webhook, `TXNAMOUNT` on the web return, `amount` from
 * the SDK) and has sent it in riyals ("198.00", "198.0", "1,093.00", 198) and in dirhams (19800). The comparison is numeric with a
 * 0.005 margin, and tries the dirham reading only when the riyal reading does not match. Three outcomes:
 *   match         the money is right
 *   mismatch      a readable amount that is not what the order costs (never accepted silently)
 *   unverifiable  no amount, or one that cannot be read: recorded (field names only), not treated as an underpayment
 */
final class SadadAmount
{
    public const MATCH = 'match';

    public const MISMATCH = 'mismatch';

    public const UNVERIFIABLE = 'unverifiable';

    /** The decimal value of what SADAD reported, or null when it cannot be read. */
    public static function parse(mixed $reported): ?float
    {
        if (is_int($reported) || is_float($reported)) {
            return is_finite((float) $reported) ? (float) $reported : null;
        }
        if (! is_string($reported)) {
            return null;
        }
        $s = str_replace([',', ' ', "\u{00A0}", 'QAR', 'qar', 'ر.ق'], '', trim($reported));
        if ($s === '' || ! preg_match('/^-?\d{1,13}(\.\d{1,6})?$/', $s)) {
            return null;
        }

        return (float) $s;
    }

    public static function compare(string $expected, mixed $reported): string
    {
        $want = self::parse($expected);
        $got = self::parse($reported);
        if ($want === null || $got === null) {
            return self::UNVERIFIABLE;
        }
        if (abs($got - $want) < 0.005) {
            return self::MATCH;
        }
        // Dirhams: a whole number that is the expected amount × 100.
        if (abs($got - round($got)) < 0.000001 && abs($got / 100 - $want) < 0.005) {
            return self::MATCH;
        }

        return self::MISMATCH;
    }

    /** The reported amount as a two-decimal riyal string for records (dirhams converted), or null. */
    public static function normalized(string $expected, mixed $reported): ?string
    {
        $got = self::parse($reported);
        if ($got === null) {
            return null;
        }
        $want = self::parse($expected);
        if ($want !== null && abs($got - $want) >= 0.005 && abs($got - round($got)) < 0.000001 && abs($got / 100 - $want) < 0.005) {
            $got /= 100;
        }

        return number_format($got, 2, '.', '');
    }
}
