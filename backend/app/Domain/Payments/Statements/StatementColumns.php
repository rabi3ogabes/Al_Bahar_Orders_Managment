<?php

namespace App\Domain\Payments\Statements;

/**
 * Which column of a bank statement holds what (docs/api/FAWRAN.md, "Bank statement matching"): the row with the column names is found among the
 * first rows, each name is compared with the English and Arabic names banks use, and the columns no name gave away are guessed from their content.
 * The person sees the result and may change any of it.
 */
final class StatementColumns
{
    /** The fields of a statement line, in the order the mapping step shows them. */
    public const FIELDS = ['date', 'description', 'reference', 'credit', 'debit', 'amount', 'type', 'balance', 'sender'];

    /** How many rows from the top may hold the column names (banks put the account details above the table). */
    public const HEADER_SCAN = 30;

    /**
     * The names banks give each column, best first. Compared folded (lower case, Arabic letter forms unified, punctuation as spaces): an exact name
     * wins over a name that only contains one of these.
     */
    private const NAMES = [
        'date' => [
            'transaction date', 'trans date', 'txn date', 'tran date', 'posting date', 'post date', 'booking date', 'date', 'entry date', 'date time',
            'transaction date time', 'value date',
            'التاريخ', 'تاريخ العمليه', 'تاريخ الحركه', 'تاريخ المعامله', 'تاريخ القيد', 'تاريخ الترحيل', 'تاريخ', 'تاريخ الاستحقاق', 'تاريخ القيمه',
        ],
        'description' => [
            'description', 'transaction description', 'narrative', 'narration', 'details', 'transaction details', 'particulars', 'remarks', 'memo',
            'payment details', 'description narrative',
            'البيان', 'الوصف', 'التفاصيل', 'تفاصيل العمليه', 'تفاصيل الحركه', 'الشرح', 'البيانات', 'ملاحظات', 'وصف العمليه',
        ],
        'reference' => [
            'reference', 'reference no', 'reference number', 'ref', 'ref no', 'ref number', 'transaction reference', 'transaction id', 'transaction no',
            'transaction number', 'trn', 'trn no', 'cheque ref', 'cheque no', 'cheque reference', 'chq ref no', 'utr', 'rrn', 'end to end id',
            'المرجع', 'رقم المرجع', 'الرقم المرجعي', 'مرجع', 'رقم العمليه', 'رقم الحركه', 'رقم المعامله', 'رقم الشيك', 'المرجع البنكي',
        ],
        'credit' => [
            'credit', 'credits', 'credit amount', 'deposit', 'deposits', 'cr', 'cr amount', 'money in', 'paid in', 'in', 'inflow', 'received',
            'دائن', 'الدائن', 'مبلغ دائن', 'المبلغ الدائن', 'ايداع', 'ايداعات', 'الايداعات', 'وارد', 'الوارد', 'له',
        ],
        'debit' => [
            'debit', 'debits', 'debit amount', 'withdrawal', 'withdrawals', 'dr', 'dr amount', 'money out', 'paid out', 'out', 'outflow',
            'مدين', 'المدين', 'مبلغ مدين', 'المبلغ المدين', 'سحب', 'سحوبات', 'السحوبات', 'صادر', 'الصادر', 'عليه',
        ],
        'amount' => [
            'amount', 'transaction amount', 'amount qar', 'value', 'net amount', 'المبلغ', 'مبلغ', 'القيمه', 'مبلغ العمليه', 'مبلغ الحركه',
        ],
        'type' => [
            'dr cr', 'cr dr', 'debit credit', 'credit debit', 'type', 'transaction type', 'indicator', 'd c', 'c d',
            'مدين دائن', 'دائن مدين', 'النوع', 'نوع العمليه', 'نوع الحركه',
        ],
        'balance' => [
            'balance', 'running balance', 'available balance', 'ledger balance', 'closing balance', 'book balance',
            'الرصيد', 'الرصيد المتاح', 'الرصيد الجاري', 'رصيد',
        ],
        'sender' => [
            'sender', 'sender name', 'from', 'from name', 'remitter', 'remitter name', 'payer', 'payer name', 'ordering party', 'ordering customer',
            'counterparty', 'counter party', 'beneficiary remitter', 'originator', 'debtor name',
            'المرسل', 'اسم المرسل', 'المحول', 'اسم المحول', 'من', 'الدافع', 'اسم الدافع', 'الطرف المقابل', 'المحول منه',
        ],
    ];

    /** @var array<string, list<string>>|null */
    private static ?array $folded = null;

    /**
     * The row (1-based) holding the column names, or 0 when the file has none: the row among the first ones whose cells name the most fields, as long
     * as they name the date and an amount.
     *
     * @param  list<list<string>>  $rows
     */
    public static function headerRow(array $rows): int
    {
        $best = 0;
        $bestScore = 0;
        foreach (array_slice($rows, 0, self::HEADER_SCAN) as $i => $row) {
            $fields = array_keys(self::byNames($row));
            $hasMoney = array_intersect($fields, ['credit', 'amount', 'debit']) !== [];
            if (! in_array('date', $fields, true) || ! $hasMoney) {
                continue;
            }
            if (count($fields) > $bestScore) {
                $best = $i + 1;
                $bestScore = count($fields);
            }
        }

        return $best;
    }

    /**
     * The columns, field => column index (0-based), from the column names and, for what they did not give away, from the content of the first lines.
     *
     * @param  list<string>  $headers  the cells of the row with the column names ([] when there is none)
     * @param  list<list<string>>  $sample  the first lines under it
     * @return array<string, int>
     */
    public static function detect(array $headers, array $sample): array
    {
        $map = self::byNames($headers);
        $taken = array_flip($map);
        $width = max(count($headers), ...array_map('count', $sample ?: [[]]));
        // A date column no name gave away: the first one most of whose cells read as dates.
        if (! isset($map['date'])) {
            for ($c = 0; $c < $width; $c++) {
                if (! isset($taken[$c]) && self::share($sample, $c, fn ($v) => StatementValues::date($v) !== null) >= 0.6) {
                    $map['date'] = $c;
                    $taken[$c] = true;
                    break;
                }
            }
        }
        // No amount column by name: the first column of amounts that is not the running balance (the last such column, when there are several).
        if (! isset($map['amount']) && ! isset($map['credit'])) {
            $numeric = [];
            for ($c = 0; $c < $width; $c++) {
                if (! isset($taken[$c]) && self::share($sample, $c, fn ($v) => self::looksLikeAmount($v)) >= 0.6) {
                    $numeric[] = $c;
                }
            }
            if ($numeric !== []) {
                $map['amount'] = $numeric[0];
                $taken[$numeric[0]] = true;
                if (! isset($map['balance']) && count($numeric) > 1) {
                    $map['balance'] = $numeric[count($numeric) - 1];
                    $taken[$map['balance']] = true;
                }
            }
        }
        // No description by name: the column with the longest text.
        if (! isset($map['description'])) {
            $longest = null;
            $len = 0;
            for ($c = 0; $c < $width; $c++) {
                if (isset($taken[$c])) {
                    continue;
                }
                $total = 0;
                foreach ($sample as $row) {
                    $v = (string) ($row[$c] ?? '');
                    $total += self::looksLikeAmount($v) || StatementValues::date($v) !== null ? 0 : mb_strlen($v);
                }
                if ($total > $len) {
                    $len = $total;
                    $longest = $c;
                }
            }
            if ($longest !== null && $len >= 8) {
                $map['description'] = $longest;
            }
        }

        return array_intersect_key($map, array_flip(self::FIELDS));
    }

    /**
     * field => column index from the column names alone. Each column serves one field and each field one column: the best names win.
     *
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public static function byNames(array $headers): array
    {
        $pairs = [];
        foreach ($headers as $c => $cell) {
            $name = self::key($cell);
            if ($name === '' || mb_strlen($name) > 60) {
                continue;
            }
            // A name that is exactly one banks use ("Value Date") is that field only, never another one it merely contains ("value").
            $exact = false;
            foreach (self::names() as $field => $names) {
                if (($rank = array_search($name, $names, true)) !== false) {
                    $pairs[] = [1000 - (int) $rank, $field, $c];
                    $exact = true;
                }
            }
            if ($exact) {
                continue;
            }
            foreach (self::names() as $field => $names) {
                foreach ($names as $rank => $syn) {
                    if (mb_strlen($syn) >= 3 && preg_match('/(^| )'.preg_quote($syn, '/').'( |$)/u', $name) === 1) {
                        $pairs[] = [500 + mb_strlen($syn) * 5 - $rank, $field, $c];
                    }
                }
            }
        }
        usort($pairs, fn ($a, $b) => $b[0] <=> $a[0] ?: $a[2] <=> $b[2]);
        $map = [];
        $used = [];
        foreach ($pairs as [, $field, $c]) {
            if (isset($map[$field]) || isset($used[$c])) {
                continue;
            }
            $map[$field] = $c;
            $used[$c] = true;
        }

        return $map;
    }

    /** A column name as compared: folded, and kept for the bank's profile so the next statement finds the same column again. */
    public static function key(?string $cell): string
    {
        $s = StatementText::fold($cell);
        // "Credit (QAR)", "Amount in QAR", «المبلغ بالريال»: the currency says nothing about the column.
        $s = trim(preg_replace('/(^| )(qar|qr|in qar|بالريال|ريال|ر ق)( |$)/u', ' ', $s) ?? $s);

        return preg_replace('/\s+/u', ' ', $s) ?? $s;
    }

    public static function looksLikeAmount(?string $v): bool
    {
        $v = trim((string) $v);

        return $v !== '' && preg_match('/\d/u', StatementText::westernDigits($v)) === 1 && StatementValues::amount($v) !== null
            && StatementValues::date($v) === null && mb_strlen($v) <= 24;
    }

    /**
     * @param  list<list<string>>  $sample
     * @param  callable(string): bool  $test
     */
    private static function share(array $sample, int $c, callable $test): float
    {
        $seen = 0;
        $ok = 0;
        foreach ($sample as $row) {
            $v = trim((string) ($row[$c] ?? ''));
            if ($v === '') {
                continue;
            }
            $seen++;
            $ok += $test($v) ? 1 : 0;
        }

        return $seen === 0 ? 0.0 : $ok / $seen;
    }

    /** @return array<string, list<string>> */
    private static function names(): array
    {
        if (self::$folded === null) {
            self::$folded = [];
            foreach (self::NAMES as $field => $names) {
                self::$folded[$field] = array_values(array_unique(array_map(fn ($n) => self::key($n), $names)));
            }
        }

        return self::$folded;
    }
}
