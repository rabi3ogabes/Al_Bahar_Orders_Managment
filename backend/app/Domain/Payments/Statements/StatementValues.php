<?php

namespace App\Domain\Payments\Statements;

/**
 * Reads the amounts and dates of a bank statement cell (docs/api/FAWRAN.md, "Bank statement matching"). Every cell is text: nothing is evaluated.
 *
 * Amounts: "1,250.50", "1.250,50", "1250", "٢٬٥٠٠٫٧٥" (Arabic digits and signs), "QAR 1,250.50", "1,250.50 CR", "(150.00)", "-150", "150-".
 * Dates: dd/mm/yyyy, dd-mm-yyyy, dd.mm.yyyy, yyyy-mm-dd, dd-MMM-yyyy, dd MMM yyyy, MMM dd, yyyy (English and Arabic month names), yyyymmdd and
 * spreadsheet day numbers, each with or without a time (HH:mm, HH:mm:ss, AM/PM, ص/م). Qatar time.
 */
final class StatementValues
{
    /** The largest amount a line may carry (the column is decimal(12,2)). */
    private const MAX_CENTS = 999_999_999_999;

    private const MONTHS = [
        'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3, 'apr' => 4, 'april' => 4, 'may' => 5, 'jun' => 6, 'june' => 6,
        'jul' => 7, 'july' => 7, 'aug' => 8, 'august' => 8, 'sep' => 9, 'sept' => 9, 'september' => 9, 'oct' => 10, 'october' => 10, 'nov' => 11,
        'november' => 11, 'dec' => 12, 'december' => 12,
        // Arabic (folded: أ → ا, ة → ه): the Gulf names and the Levantine ones.
        'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يونيه' => 6, 'يوليو' => 7, 'يوليه' => 7, 'اغسطس' => 8,
        'سبتمبر' => 9, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12,
        'كانون الثاني' => 1, 'شباط' => 2, 'اذار' => 3, 'نيسان' => 4, 'ايار' => 5, 'حزيران' => 6, 'تموز' => 7, 'اب' => 8, 'ايلول' => 9,
        'تشرين الاول' => 10, 'تشرين الثاني' => 11, 'كانون الاول' => 12,
    ];

    /**
     * An amount as a positive decimal with two places and its sign: -1 for money out (a minus, brackets, "DR", «مدين»), 1 otherwise. Null when the
     * cell holds no amount. A cell such as "150.00 CR" is money in, "150.00 DR" money out.
     *
     * @return array{amount: string, sign: int, explicit: bool}|null explicit: the cell itself said which way the money went
     */
    public static function amount(?string $cell): ?array
    {
        $s = trim(StatementText::westernDigits((string) $cell));
        if ($s === '') {
            return null;
        }
        $s = mb_strtolower($s, 'UTF-8');
        $s = str_replace(["\u{00A0}", "\u{202F}", "\u{2009}", ' ', "'", '’'], '', $s);
        $sign = 1;
        $explicit = false;
        if (preg_match('/(^|[^a-z])(dr|debit)([^a-z]|$)/u', $s) || str_contains($s, 'مدين')) {
            $sign = -1;
            $explicit = true;
        } elseif (preg_match('/(^|[^a-z])(cr|credit)([^a-z]|$)/u', $s) || str_contains($s, 'دائن')) {
            $explicit = true;
        }
        if (preg_match('/^\((.*)\)$/u', $s, $m) || preg_match('/^\(.*\)[^\d]*$/u', $s)) {
            $sign = -1;
            $explicit = true;
            $s = str_replace(['(', ')'], '', $s);
        }
        // Currency names and words around the number go; what is left must be one number with an optional sign.
        $s = preg_replace('/[^\d.,+\-−]/u', '', $s) ?? '';
        $s = str_replace('−', '-', $s);
        if (preg_match('/^([+-]?)([\d.,]+)([+-]?)$/', $s, $m) !== 1) {
            return null;
        }
        if ($m[1] === '-' || $m[3] === '-') {
            $sign = -1;
            $explicit = true;
        } elseif ($m[1] === '+' || $m[3] === '+') {
            $explicit = true;
        }
        $cents = self::cents($m[2]);
        if ($cents === null || $cents > self::MAX_CENTS) {
            return null;
        }

        return ['amount' => intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT), 'sign' => $sign, 'explicit' => $explicit];
    }

    /** "1,234.56" → 123456 (cents): the last "." or "," followed by one or two digits (or "." alone) is the decimal sign, the others group thousands. */
    private static function cents(string $n): ?int
    {
        if (preg_match('/\d/', $n) !== 1 || preg_match('/[.,]{2}/', $n) === 1) {
            return null;
        }
        $lastDot = strrpos($n, '.');
        $lastComma = strrpos($n, ',');
        $decimal = null;
        if ($lastDot !== false && $lastComma !== false) {
            $decimal = max($lastDot, $lastComma);
        } elseif ($lastDot !== false) {
            // One dot is a decimal point ("1234.5"); several group thousands ("1.234.567").
            $decimal = substr_count($n, '.') === 1 ? $lastDot : null;
        } elseif ($lastComma !== false) {
            // "1234,50" is a decimal comma; "1,234" and "1,234,567" group thousands.
            $after = strlen($n) - $lastComma - 1;
            $decimal = substr_count($n, ',') === 1 && $after > 0 && $after <= 2 ? $lastComma : null;
        }
        $int = $decimal === null ? $n : substr($n, 0, $decimal);
        $frac = $decimal === null ? '' : substr($n, $decimal + 1);
        $int = str_replace([',', '.'], '', $int);
        if ($int === '') {
            $int = '0';
        }
        if (preg_match('/^\d+$/', $int) !== 1 || ($frac !== '' && preg_match('/^\d+$/', $frac) !== 1) || strlen(ltrim($int, '0')) > 13) {
            return null;
        }
        $frac = str_pad($frac, 3, '0');
        $cents = (int) $int * 100 + (int) substr($frac, 0, 2);
        // Half up on the third decimal (a spreadsheet may give 150.005 for 150.01).
        if ((int) $frac[2] >= 5) {
            $cents++;
        }

        return $cents;
    }

    /**
     * A date (and the time, when the statement gives one) in Qatar time. $order says how to read 03/04/2026: dmy (3 April, the Qatar way) or mdy.
     *
     * @return array{date: string, time: ?string}|null date Y-m-d, time H:i:s
     */
    public static function date(?string $cell, string $order = 'dmy'): ?array
    {
        $s = trim(StatementText::westernDigits((string) $cell));
        if ($s === '') {
            return null;
        }
        $s = mb_strtolower(preg_replace('/\s+/u', ' ', $s) ?? '', 'UTF-8');
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه']);
        $time = null;
        // The time, when there is one: "14:05", "2:05 pm", "14:05:09", "02:05 م", "t14:05:09+03:00".
        if (preg_match('/(?:^|[ t])(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?\s*(am|pm|a\.m\.|p\.m\.|ص|م)?(?:\s*(?:z|[+-]\d{2}:?\d{2}))?$/u', $s, $tm, PREG_OFFSET_CAPTURE) === 1) {
            $h = (int) $tm[1][0];
            $i = (int) $tm[2][0];
            $sec = isset($tm[3]) && $tm[3][0] !== '' ? (int) $tm[3][0] : 0;
            $ap = $tm[4][0] ?? '';
            if (in_array($ap, ['pm', 'p.m.', 'م'], true) && $h < 12) {
                $h += 12;
            } elseif (in_array($ap, ['am', 'a.m.', 'ص'], true) && $h === 12) {
                $h = 0;
            }
            if ($h > 23 || $i > 59 || $sec > 59) {
                return null;
            }
            $time = sprintf('%02d:%02d:%02d', $h, $i, $sec);
            $s = trim(substr($s, 0, $tm[0][1]));
        }
        $s = trim($s, ' ,');
        [$y, $mo, $d] = [0, 0, 0];
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $s, $m) === 1) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4}|\d{2})$/', $s, $m) === 1) {
            [$a, $b] = [(int) $m[1], (int) $m[2]];
            [$d, $mo] = $order === 'mdy' ? [$b, $a] : [$a, $b];
            $y = self::year($m[3]);
        } elseif (preg_match('/^(\d{1,2})[-\/. ]?(\p{L}[\p{L} ]*?)[-\/., ]+(\d{4}|\d{2})$/u', $s, $m) === 1 && ($mn = self::month($m[2])) !== null) {
            [$d, $mo, $y] = [(int) $m[1], $mn, self::year($m[3])];
        } elseif (preg_match('/^(?:\p{L}+,? )?(\p{L}[\p{L} ]*?)[-\/. ]?(\d{1,2})(?:st|nd|rd|th)?,? (\d{4})$/u', $s, $m) === 1 && ($mn = self::month($m[1])) !== null) {
            [$d, $mo, $y] = [(int) $m[2], $mn, (int) $m[3]];
        } elseif (preg_match('/^(20\d{2})(\d{2})(\d{2})$/', $s, $m) === 1) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif ($time === null && preg_match('/^(\d{5})(?:\.(\d+))?$/', $s, $m) === 1 && (int) $m[1] >= 36526 && (int) $m[1] <= 73050) {
            // A spreadsheet day number (days since 30 December 1899; 36526 is 1 January 2000), its fraction the time of day.
            $base = new \DateTimeImmutable('1899-12-30 00:00:00', new \DateTimeZone('UTC'));
            $date = $base->modify('+'.(int) $m[1].' days');
            if (isset($m[2])) { // an unmatched trailing group is left out of $m, a matched one has digits
                $secs = (int) round((float) ('0.'.$m[2]) * 86400);
                $time = $secs > 0 && $secs < 86400 ? gmdate('H:i:s', $secs) : null;
            }

            return ['date' => $date->format('Y-m-d'), 'time' => $time];
        } else {
            return null;
        }
        if ($y < 2000 || $y > 2099 || ! checkdate($mo, $d, $y)) {
            return null;
        }

        return ['date' => sprintf('%04d-%02d-%02d', $y, $mo, $d), 'time' => $time];
    }

    /**
     * How the file writes its dates such as 03/04/2026: dmy unless one of them can only be month-first (04/23/2026 and none like 23/04/2026).
     *
     * @param  iterable<string|null>  $cells
     */
    public static function guessOrder(iterable $cells): string
    {
        $dayFirst = false;
        $monthFirst = false;
        foreach ($cells as $cell) {
            if (preg_match('/^\s*(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2}|\d{4})\b/', StatementText::westernDigits((string) $cell), $m) !== 1) {
                continue;
            }
            $dayFirst = $dayFirst || (int) $m[1] > 12;
            $monthFirst = $monthFirst || (int) $m[2] > 12;
        }

        return $monthFirst && ! $dayFirst ? 'mdy' : 'dmy';
    }

    private static function year(string $y): int
    {
        return strlen($y) === 2 ? 2000 + (int) $y : (int) $y;
    }

    private static function month(string $name): ?int
    {
        $name = trim(preg_replace('/\s+/u', ' ', rtrim($name, '.')) ?? '');

        return self::MONTHS[$name] ?? null;
    }
}
