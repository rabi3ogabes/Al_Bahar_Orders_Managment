<?php

namespace App\Domain\Payments\Statements;

use Illuminate\Support\Str;

/**
 * Text helpers of the bank statement matching (docs/api/FAWRAN.md, "Bank statement matching"): every cell is plain text, Arabic and English are folded
 * the same way before they are compared (case, Arabic letter forms, diacritics, Arabic digits), and two names are compared across scripts with a
 * consonant outline ("Noor Al-Kuwari" and «نور الكواري» both become "nr kr").
 */
final class StatementText
{
    /** Words that say nothing about who sent the money: titles, "bin", and what banks write around a transfer. */
    private const NAME_STOP = [
        'al', 'el', 'bin', 'ben', 'bint', 'ibn', 'abu', 'mr', 'mrs', 'ms', 'miss', 'dr', 'sheikh', 'shaikh', 'sh', 'the', 'and', 'from', 'to', 'by', 'for',
        'fawran', 'trf', 'transfer', 'tfr', 'ft', 'ref', 'inward', 'incoming', 'credit', 'payment', 'pmt', 'ipp', 'instant', 'qar', 'order', 'no',
        'بن', 'بنت', 'ابن', 'ابو', 'السيد', 'السيده', 'الشيخ', 'شيخ', 'من', 'الى', 'تحويل', 'فوران', 'حواله', 'وارد', 'طلب', 'رقم', 'ريال',
    ];

    /** Arabic letters as the consonant they sound like (long vowels and the glottal stop vanish, like the vowels of the Latin side). */
    private const ARABIC_SOUNDS = [
        'ا' => '', 'ب' => 'b', 'ت' => 't', 'ث' => 't', 'ج' => 'j', 'ح' => 'h', 'خ' => 'k', 'د' => 'd', 'ذ' => 'd', 'ر' => 'r', 'ز' => 'z', 'س' => 's',
        'ش' => 's', 'ص' => 's', 'ض' => 'd', 'ط' => 't', 'ظ' => 'z', 'ع' => '', 'غ' => 'g', 'ف' => 'f', 'ق' => 'k', 'ك' => 'k', 'ل' => 'l', 'م' => 'm',
        'ن' => 'n', 'ه' => 'h', 'و' => '', 'ي' => '', 'ء' => '', 'پ' => 'b', 'چ' => 'j', 'گ' => 'g', 'ڤ' => 'f',
    ];

    private const LATIN_SOUNDS = [
        'kh' => 'k', 'gh' => 'g', 'sh' => 's', 'th' => 't', 'dh' => 'd', 'ch' => 's', 'ph' => 'f', 'q' => 'k', 'c' => 'k', 'x' => 'ks', 'p' => 'b', 'v' => 'f',
    ];

    /** Arabic-Indic and Eastern Arabic-Indic digits as western digits, and the Arabic decimal and thousands signs as "." and ",". */
    public static function westernDigits(string $value): string
    {
        static $map = null;
        if ($map === null) {
            $map = ['٫' => '.', '٬' => ','];
            foreach (['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'] as $i => $d) {
                $map[$d] = (string) $i;
            }
            foreach (['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'] as $i => $d) {
                $map[$d] = (string) $i;
            }
        }

        return strtr($value, $map);
    }

    /** Lower case, western digits, Arabic letter forms unified (أ إ آ → ا, ى → ي, ة → ه), no diacritics or tatweel, punctuation as single spaces. */
    public static function fold(?string $value): string
    {
        $s = mb_strtolower(self::westernDigits((string) $value), 'UTF-8');
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s) ?? '';
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ة' => 'ه', 'ؤ' => 'و', 'ئ' => 'ي']);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '';

        return trim($s);
    }

    /** Letters and digits only, upper case: how two bank references are compared ("FT-26/123 45" = "FT2612345"). */
    public static function compact(?string $value): string
    {
        return strtoupper(str_replace(' ', '', self::fold($value)));
    }

    /**
     * A cell kept as plain text: no markup, no control or direction-override characters, one line, trimmed and cut to $max characters. Null when empty.
     * Nothing in a cell is ever evaluated: a cell that starts with "=" is the text "=...".
     */
    public static function plain(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $value === '' ? null : Str::limit($value, $max, '');
    }

    /** @return list<string> the words of a name that can identify a person */
    public static function nameTokens(?string $value, int $limit = 40): array
    {
        $out = [];
        foreach (explode(' ', self::fold($value)) as $t) {
            if ($t === '' || preg_match('/\d/', $t)) {
                continue;
            }
            if (preg_match('/^\p{Arabic}/u', $t) && str_starts_with($t, 'ال') && mb_strlen($t) > 3) {
                $t = mb_substr($t, 2);
            }
            if (mb_strlen($t) < 2 || in_array($t, self::NAME_STOP, true)) {
                continue;
            }
            $out[] = $t;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * How much the name of a customer is found in $text (a sender column or the whole narrative), 0 to 1: the best matching one or two words of the name
     * (first and family name), each compared with every word of the text, in the same script or by their consonant outline across scripts.
     */
    public static function nameSimilarity(?string $name, ?string $text): float
    {
        $c = array_slice(self::nameTokens($name), 0, 6);
        $t = self::nameTokens($text);
        if ($c === [] || $t === []) {
            return 0.0;
        }
        $best = [];
        foreach ($c as $a) {
            $m = 0.0;
            foreach ($t as $b) {
                $m = max($m, self::tokenSimilarity($a, $b));
                if ($m >= 1.0) {
                    break;
                }
            }
            $best[] = $m;
        }
        rsort($best);
        $k = min(2, count($best), count($t));
        $k = max(1, $k);

        return round(array_sum(array_slice($best, 0, $k)) / $k, 3);
    }

    public static function tokenSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }
        $r = self::ratio($a, $b);
        $sa = self::outline($a);
        $sb = self::outline($b);
        if ($sa !== '' && $sa === $sb) {
            // The same consonants: «محمد» and Mohammed; a one-letter outline («علي» and Ali) is a weaker sign.
            return max($r, mb_strlen($sa) >= 2 ? 0.9 : 0.8);
        }
        if (mb_strlen($sa) >= 3 && mb_strlen($sb) >= 3) {
            return max($r, self::ratio($sa, $sb) * 0.85);
        }

        return $r;
    }

    /** The consonants of a word, the same for its Arabic and its Latin spelling: "Mohammed" and «محمد» → "mhmd". */
    public static function outline(string $word): string
    {
        if (preg_match('/\p{Arabic}/u', $word)) {
            $s = '';
            foreach (mb_str_split($word) as $ch) {
                $s .= self::ARABIC_SOUNDS[$ch] ?? '';
            }
        } else {
            $s = strtr(strtolower(preg_replace('/[^a-z]/i', '', $word) ?? ''), self::LATIN_SOUNDS);
            // A final "h" after a vowel is the Arabic ta marbuta or ha («فاطمة» = Fatimah = Fatima).
            $s = preg_replace('/(?<=[aeiouy])h$/', '', $s) ?? $s;
            $s = preg_replace('/[aeiouyw]/', '', $s) ?? $s;
        }
        $s = preg_replace('/h$/', '', $s) ?? $s;

        return preg_replace('/(.)\1+/', '$1', $s) ?? $s;
    }

    /** 1 − edit distance / longer length, on characters (Arabic included). */
    public static function ratio(string $a, string $b): float
    {
        $x = mb_str_split($a);
        $y = mb_str_split($b);
        $n = count($x);
        $m = count($y);
        if ($n === 0 || $m === 0) {
            return 0.0;
        }
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + ($x[$i - 1] === $y[$j - 1] ? 0 : 1));
            }
            $prev = $cur;
        }

        return 1 - $prev[$m] / max($n, $m);
    }
}
