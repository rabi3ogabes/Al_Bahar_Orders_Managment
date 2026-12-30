<?php

namespace App\Domain\Payments\Services;

use App\Domain\Payments\Models\FawranTransfer;
use App\Support\BusinessTime;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * A Fawran transfer as the staff see it (staff API and dashboard): the order, the branch, what was expected and what the customer reported, the
 * bank reference with a warning when another order already used it, and a short-lived signed link to the receipt. Never the receipt's path.
 */
final class FawranPresenter
{
    public function __construct(private readonly FawranService $fawran, private readonly FawranReceiptStore $receipts) {}

    /**
     * @param  Collection<int, FawranTransfer>  $transfers  loaded with order, branch, payment and reviewer
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $transfers, bool $dashboard = false): array
    {
        $duplicates = $this->fawran->duplicates($transfers);

        return $transfers->map(fn (FawranTransfer $t) => $this->row($t, $duplicates[$t->id] ?? null, $dashboard))->values()->all();
    }

    /**
     * @param  array{order_number: string, status: string}|null  $duplicate
     * @return array<string, mixed>
     */
    public function row(FawranTransfer $t, ?array $duplicate, bool $dashboard = false): array
    {
        $o = $t->order;
        $b = $t->branch;

        return [
            'id' => $t->id,
            'status' => $t->status,
            // customer (the app or the web store) | statement (finance found the money in the bank statement and recorded the report: no receipt)
            // | staff (the branch or an admin checked the bank account and confirmed it from the order itself: no receipt).
            'source' => $t->source,
            'attempt' => $t->payment?->attempt,
            'order' => $o === null ? null : ['id' => $o->id, 'number' => $o->number, 'customer_name' => $o->customer_name, 'customer_phone' => $o->customer_phone,
                'status' => $o->status->value, 'payment_status' => $o->payment_status->value],
            'branch' => $b === null ? null : ['id' => $b->id, 'code' => $b->code, 'name' => $b->localized('name')],
            'expected_amount' => $t->expected()->jsonSerialize(),
            'reported_amount' => $t->reported()->jsonSerialize(),
            'amount_matches' => $t->amountMatches(),
            'received_amount' => $t->received_amount !== null ? Money::of((string) $t->received_amount)->jsonSerialize() : null,
            'sender_name' => $t->sender_name,
            'sender_account_hint' => $t->sender_account_hint,
            'sender_bank' => $t->sender_bank,
            'bank_reference' => $t->bank_reference,
            'sent_at' => BusinessTime::iso($t->sent_at),
            'submitted_at' => BusinessTime::iso($t->created_at),
            'waiting_minutes' => $t->isWaiting() ? $t->waitingMinutes() : null,
            'receipt_url' => $this->receipts->url($t, $dashboard),
            'duplicate_reference' => $duplicate,
            'reviewed_by' => $t->reviewer ? ['id' => $t->reviewer->id, 'name' => $t->reviewer->name] : null,
            'reviewed_at' => BusinessTime::iso($t->reviewed_at),
            'reject_reason' => $t->reject_reason,
            'reject_reason_label' => $t->reject_reason !== null ? __('fawran.reason.'.$t->reject_reason) : null,
            'review_note' => $t->review_note,
        ];
    }
}
