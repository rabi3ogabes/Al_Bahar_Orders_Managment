<?php

namespace App\Domain\Payments\Statements;

use App\Domain\Identity\Support\BranchScope;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\FawranService;
use App\Support\BusinessTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Suggests which Fawran transfer (or which order still waiting for one) a credit line of the bank statement pays (docs/api/FAWRAN.md, "Bank
 * statement matching"). It only suggests: a person confirms.
 *
 * Each candidate earns points for what the line shows:
 *   amount equal to what the order costs          +40   (equal to what the customer reported instead: +20; more: +5; less: −30)
 *   the order number in the reference/description +35   (its digits alone: +25)
 *   the bank reference the customer reported       +35   (found inside the description: +30)
 *   the sender's name                              +15   (similar: +8), Arabic and English compared alike
 *   the last digits of the customer's account      +5
 *   the date within 2 days of the transfer         +10   (further: −20; before the order was placed: −40)
 * High: 70 or more with the exact amount and nothing against it. Medium: 45 or more. Low: 20 or more. Under 20 there is no suggestion. When two
 * candidates (or two lines) are within 10 points of each other the suggestion drops one level ("several candidates"). A transfer or an order is
 * suggested for one line only: the best pairs are taken first.
 */
final class StatementMatcher
{
    public const HIGH = 70;

    public const MEDIUM = 45;

    public const LOW = 20;

    public const TIE = 10;

    public const WINDOW_DAYS = 2;

    /** How many waiting transfers and orders are compared at most (the oldest beyond that wait for the next statement). */
    private const MAX_CANDIDATES = 3000;

    /** @var list<array<string, mixed>>|null */
    private ?array $pool = null;

    /** @var array<int, list<int>> amount in cents → candidates */
    private array $byAmount = [];

    /** @var array<string, list<int>> order number digits → candidates */
    private array $byNumber = [];

    /** @var array<string, list<int>> bank reference → candidates */
    private array $byReference = [];

    /**
     * Suggestions for credit lines: line id => suggestion, or null when nothing scores enough. $taken: candidates kept on other lines ("transfer:id",
     * "order:id"), never suggested again.
     *
     * @param  iterable<BankStatementLine>  $lines
     * @param  array<string, bool>  $taken
     * @return array<string, array{kind: string, transfer_id: ?string, order_id: string, score: int, confidence: string, reasons: list<string>}|null>
     */
    public function match(iterable $lines, BranchScope $scope, array $taken = []): array
    {
        $pool = $this->load($scope);
        $pairs = [];
        $perLine = [];
        $perCandidate = [];
        $out = [];
        foreach ($lines as $line) {
            $out[$line->id] = null;
            foreach ($this->near($line) as $i) {
                $c = $pool[$i];
                if (isset($taken[$c['key']])) {
                    continue;
                }
                $s = $this->score($line, $c);
                if ($s['score'] < self::LOW) {
                    continue;
                }
                $pairs[] = [$s['score'], $c['kind'] === BankStatementLine::KIND_TRANSFER ? 1 : 0, 0, -$line->line_no, $line, $i, $s];
                $perLine[$line->id][] = $s['score'];
                $perCandidate[$i][$line->id] = $s['score'];
            }
        }
        // Between candidates as good for a line, the one no other line wants as much goes first: a line that fits two transfers equally must not
        // take the one that another line names by its reference or order number.
        foreach ($pairs as $k => $p) {
            $others = $perCandidate[$p[5]];
            unset($others[$p[4]->id]);
            $pairs[$k][2] = $others === [] ? 0 : -max($others);
        }
        usort($pairs, fn ($a, $b) => [$b[0], $b[1], $b[2], $b[3]] <=> [$a[0], $a[1], $a[2], $a[3]]);
        $usedLine = [];
        $usedCandidate = [];
        foreach ($pairs as [$score, , , , $line, $i, $s]) {
            if (isset($usedLine[$line->id]) || isset($usedCandidate[$i])) {
                continue;
            }
            $usedLine[$line->id] = true;
            $usedCandidate[$i] = true;
            $c = $pool[$i];
            $reasons = $s['reasons'];
            $confidence = $this->confidence($s);
            // Another candidate nearly as good for this line, or another line nearly as good for this candidate: a person must look closer.
            $lineScores = $perLine[$line->id];
            rsort($lineScores);
            $candidateScores = array_values($perCandidate[$i]);
            rsort($candidateScores);
            if (count($lineScores) > 1 && $lineScores[1] >= $score - self::TIE) {
                $reasons[] = 'several_candidates';
                $confidence = $this->lower($confidence);
            } elseif (count($candidateScores) > 1 && $candidateScores[1] >= $score - self::TIE) {
                $reasons[] = 'several_lines';
                $confidence = $this->lower($confidence);
            }
            $out[$line->id] = ['kind' => $c['kind'], 'transfer_id' => $c['transfer_id'], 'order_id' => $c['order_id'], 'score' => $score,
                'confidence' => $confidence, 'reasons' => $reasons];
        }

        return $out;
    }

    /**
     * The score of one line against one transfer or order a person picked (linking by hand), with its confidence.
     *
     * @return array{score: int, confidence: string, reasons: list<string>}
     */
    public function assess(BankStatementLine $line, ?FawranTransfer $transfer, Order $order): array
    {
        $c = $transfer !== null ? $this->transferCandidate($transfer, $order) : $this->orderCandidate($order);
        $s = $this->score($line, $c);

        return ['score' => $s['score'], 'confidence' => $s['score'] < self::LOW ? 'low' : $this->confidence($s), 'reasons' => $s['reasons']];
    }

    /**
     * @param  array<string, mixed>  $c
     * @return array{score: int, reasons: list<string>, exact: bool, against: bool, short: bool}
     */
    public function score(BankStatementLine $line, array $c): array
    {
        $score = 0;
        $reasons = [];
        $against = false;
        $cents = $this->cents((string) $line->amount);
        $exact = $cents === $c['expected'];
        if ($exact) {
            $score += 40;
            $reasons[] = 'amount_matches';
        } elseif ($c['reported'] !== null && $cents === $c['reported']) {
            $score += 20;
            $reasons[] = 'amount_as_reported';
        } elseif ($cents > $c['expected']) {
            $score += 5;
            $reasons[] = 'amount_more';
        } else {
            // Less than the order: still shown (Low) when the order number or the reference says which it is, since confirming it is refused.
            $score -= 20;
            $reasons[] = 'amount_short';
            $against = true;
        }

        $ref = StatementText::fold($line->reference);
        $desc = StatementText::fold($line->description);
        $numbers = fn (string $text) => $this->numbers($text);
        [$refPrefixed, $refBare] = $numbers($ref);
        [$descPrefixed, $descBare] = $numbers($desc.' '.StatementText::fold($line->sender_name));
        $digits = $c['digits'];
        if ($digits !== '' && isset($refPrefixed[$digits])) {
            $score += 35;
            $reasons[] = 'order_number_in_reference';
        } elseif ($digits !== '' && isset($descPrefixed[$digits])) {
            $score += 35;
            $reasons[] = 'order_number_in_description';
        } elseif ($digits !== '' && (isset($refBare[$digits]) || isset($descBare[$digits]))) {
            $score += 25;
            $reasons[] = 'order_digits_in_text';
        }

        if ($c['reference'] !== null) {
            $lineRef = StatementText::compact($line->reference);
            if ($lineRef !== '' && $lineRef === $c['reference']) {
                $score += 35;
                $reasons[] = 'reference_matches';
            } elseif (strlen($c['reference']) >= 6 && str_contains(StatementText::compact($line->reference.' '.$line->description), $c['reference'])) {
                $score += 30;
                $reasons[] = 'reference_in_description';
            }
        }

        $who = $line->sender_name !== null && $line->sender_name !== '' ? $line->sender_name : $line->description;
        $similar = 0.0;
        foreach ($c['names'] as $name) {
            $similar = max($similar, StatementText::nameSimilarity($name, $who));
        }
        if ($similar >= 0.85) {
            $score += 15;
            $reasons[] = 'name_matches';
        } elseif ($similar >= 0.6) {
            $score += 8;
            $reasons[] = 'name_similar';
        }

        if ($c['hint'] !== null && preg_match('/(^|[^\d])'.$c['hint'].'( |$)/', $ref.' '.$desc) === 1) {
            $score += 5;
            $reasons[] = 'account_matches';
        }

        if ($line->booked_on !== null) {
            $day = $line->booked_on->format('Y-m-d');
            $before = $this->days($c['placed'], $day);
            $gap = $this->days($c['anchor'], $day);
            if ($before < -1) {
                $score -= 40;
                $reasons[] = 'before_order';
                $against = true;
            } elseif (abs($gap) <= self::WINDOW_DAYS) {
                $score += 10;
                $reasons[] = 'date_matches';
            } else {
                $score -= 20;
                $reasons[] = 'date_outside_window';
                $against = true;
            }
        }

        return ['score' => $score, 'reasons' => $reasons, 'exact' => $exact, 'against' => $against, 'short' => in_array('amount_short', $reasons, true)];
    }

    /** @param array{score: int, exact: bool, against: bool, short: bool} $s */
    private function confidence(array $s): string
    {
        return match (true) {
            $s['short'] => 'low',
            $s['score'] >= self::HIGH && $s['exact'] && ! $s['against'] => 'high',
            $s['score'] >= self::MEDIUM => 'medium',
            default => 'low',
        };
    }

    private function lower(string $confidence): string
    {
        return $confidence === 'high' ? 'medium' : 'low';
    }

    /**
     * The candidates a line may be compared with: those of the same amount (expected or reported), and those whose order number or bank reference
     * appears on the line (a different amount is then still worth showing: the customer sent more, or less).
     *
     * @return list<int>
     */
    private function near(BankStatementLine $line): array
    {
        $hits = $this->byAmount[$this->cents((string) $line->amount)] ?? [];
        $text = StatementText::fold($line->reference.' '.$line->description.' '.$line->sender_name);
        [$prefixed, $bare] = $this->numbers($text);
        foreach (array_keys($prefixed + $bare) as $digits) {
            array_push($hits, ...($this->byNumber[(string) $digits] ?? []));
        }
        $compact = StatementText::compact($line->reference.' '.$line->description);
        $lineRef = StatementText::compact($line->reference);
        if ($lineRef !== '') {
            array_push($hits, ...($this->byReference[$lineRef] ?? []));
        }
        if ($compact !== '') {
            foreach ($this->byReference as $ref => $ids) {
                if (strlen($ref) >= 6 && str_contains($compact, $ref)) {
                    array_push($hits, ...$ids);
                }
            }
        }

        return array_values(array_unique($hits));
    }

    /**
     * Order numbers on a line: "AB100024" (or "AB 100024", "ab-100024") and digits standing alone.
     *
     * @return array{0: array<string, true>, 1: array<string, true>}
     */
    private function numbers(string $folded): array
    {
        $prefixed = [];
        $bare = [];
        if (preg_match_all('/(?:^| )ab ?(\d{5,9})(?= |$)/', $folded, $m) > 0) {
            foreach ($m[1] as $d) {
                $prefixed[$d] = true;
            }
        }
        if (preg_match_all('/(?:^| )(\d{5,9})(?= |$)/', $folded, $m) > 0) {
            foreach ($m[1] as $d) {
                $bare[$d] = true;
            }
        }

        return [$prefixed, $bare];
    }

    /** @return list<array<string, mixed>> */
    private function load(BranchScope $scope): array
    {
        if ($this->pool !== null) {
            return $this->pool;
        }
        $pool = [];
        $transfers = $scope->apply(FawranTransfer::query()->where('status', FawranTransfer::SUBMITTED), 'branch_id')
            ->with('order:id,number,customer_name,placed_at')->orderBy('created_at')->limit(self::MAX_CANDIDATES)->get();
        foreach ($transfers as $t) {
            if ($t->order !== null) {
                $pool[] = $this->transferCandidate($t, $t->order);
            }
        }
        $orders = Order::query()->where('payment_method', FawranService::METHOD)->where('status', OrderStatus::PendingPayment->value)
            ->whereNotIn('payment_status', [PS::Paid->value, PS::PartiallyRefunded->value, PS::Refunded->value])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fawran_transfers')->whereColumn('fawran_transfers.order_id', 'orders.id')
                ->where('fawran_transfers.status', FawranTransfer::SUBMITTED))
            ->when(! $scope->all, fn (Builder $q) => $q->whereExists(fn ($f) => $scope->apply(
                $f->selectRaw('1')->from('order_fulfillments')->whereColumn('order_fulfillments.order_id', 'orders.id'), 'order_fulfillments.branch_id')))
            ->orderBy('placed_at')->limit(self::MAX_CANDIDATES)
            ->get(['id', 'number', 'customer_name', 'placed_at', 'grand_total', 'paid_total']);
        foreach ($orders as $o) {
            $pool[] = $this->orderCandidate($o);
        }
        foreach ($pool as $i => $c) {
            $this->byAmount[$c['expected']][] = $i;
            if ($c['reported'] !== null && $c['reported'] !== $c['expected']) {
                $this->byAmount[$c['reported']][] = $i;
            }
            if ($c['digits'] !== '') {
                $this->byNumber[$c['digits']][] = $i;
            }
            if ($c['reference'] !== null) {
                $this->byReference[$c['reference']][] = $i;
            }
        }

        return $this->pool = $pool;
    }

    /** @return array<string, mixed> */
    private function transferCandidate(FawranTransfer $t, Order $order): array
    {
        $ref = StatementText::compact($t->bank_reference);
        $placed = $this->day($order->placed_at);
        $anchor = $t->sent_at !== null ? $this->day($t->sent_at) : $this->day($t->created_at);

        return [
            'kind' => BankStatementLine::KIND_TRANSFER, 'key' => 'transfer:'.$t->id, 'transfer_id' => $t->id, 'order_id' => $order->id,
            'digits' => $this->digits((string) $order->number), 'expected' => $this->cents((string) $t->expected_amount),
            'reported' => $t->reported_amount !== null ? $this->cents((string) $t->reported_amount) : null,
            'reference' => strlen($ref) >= 4 ? $ref : null, 'names' => array_values(array_filter([$t->sender_name, $order->customer_name])),
            'hint' => preg_match('/^\d{4}$/', (string) $t->sender_account_hint) === 1 ? (string) $t->sender_account_hint : null,
            'placed' => $placed ?? $anchor, 'anchor' => $anchor ?? $placed,
        ];
    }

    /** @return array<string, mixed> */
    private function orderCandidate(Order $o): array
    {
        $due = Money::of((string) $o->grand_total)->minus(Money::of((string) ($o->paid_total ?? '0')))->max(Money::zero());
        $placed = $this->day($o->placed_at);

        return [
            'kind' => BankStatementLine::KIND_ORDER, 'key' => 'order:'.$o->id, 'transfer_id' => null, 'order_id' => $o->id,
            'digits' => $this->digits((string) $o->number), 'expected' => $this->cents($due->toDecimal()), 'reported' => null, 'reference' => null,
            'names' => array_values(array_filter([(string) $o->customer_name])), 'hint' => null, 'placed' => $placed, 'anchor' => $placed,
        ];
    }

    /** "AB100024" → "100024". */
    private function digits(string $number): string
    {
        return preg_replace('/\D+/', '', $number) ?? '';
    }

    private function cents(string $decimal): int
    {
        return Money::of($decimal === '' ? '0' : $decimal)->minor;
    }

    private function day(mixed $at): ?string
    {
        if ($at === null) {
            return null;
        }

        return CarbonImmutable::parse($at)->setTimezone(BusinessTime::zone())->format('Y-m-d');
    }

    /** Days from $from to $to (negative when $to is earlier); 0 when $from is unknown. */
    private function days(?string $from, string $to): int
    {
        if ($from === null) {
            return 0;
        }

        return (int) round((strtotime($to.' 00:00:00 UTC') - strtotime($from.' 00:00:00 UTC')) / 86400);
    }
}
