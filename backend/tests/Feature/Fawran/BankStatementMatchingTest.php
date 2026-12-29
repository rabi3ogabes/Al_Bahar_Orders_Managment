<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Payments\Enums\PaymentStatus as PS;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\BankStatementService;
use App\Domain\Payments\Services\FawranPresenter;
use App\Domain\Payments\Services\FawranService;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/FawranSupport.php';
require_once __DIR__.'/BankStatementSupport.php';

/*
 * Matching the bank statement with the Fawran transfers (docs/api/FAWRAN.md, "Bank statement matching"): suggestions with a confidence and their
 * reasons, a person confirms, each confirmation goes through FawranService and all its rules, and a line is used once.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->w = commerceWorld([50, 50], [50, 50]);
    fawranOn();
    [$this->o1] = fawranPlace($this->w);          // reported with a bank reference
    [$this->o2] = fawranPlace($this->w, 2);       // reported, the order number in the narrative
    [$this->o3] = fawranPlace($this->w, 3);       // never reported
    $this->actingAs($this->w->customer);
    fawranReport($this->o1, ['bank_reference' => 'FT555001'])->assertOk();
    fawranReport($this->o2, ['bank_reference' => 'QNB-77-123', 'sender_name' => 'Sara Ahmed'])->assertOk();
    $this->t1 = fawranLatest($this->o1);
    $this->t2 = fawranLatest($this->o2);
    $this->e1 = (string) $this->o1->fresh()->grand_total;
    $this->e2 = (string) $this->o2->fresh()->grand_total;
    $this->e3 = (string) $this->o3->fresh()->grand_total;
    $this->finance = staffWithRole('accountant');
    $this->svc = app(BankStatementService::class);
});

function lineAt(object $s, int $lineNo): BankStatementLine
{
    return BankStatementLine::where('bank_statement_id', $s->id)->where('line_no', $lineNo)->firstOrFail();
}

it('suggests the transfer or the order each credit pays, with a confidence and the reasons, and suggests nothing for the rest', function () {
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'FAWRAN TRF FROM NOOR KUWARI', 'reference' => 'FT555001', 'credit' => $this->e1],
        ['description' => 'IPP INWARD '.$this->o2->number.' SARA', 'reference' => 'X9', 'credit' => $this->e2],
        ['description' => 'TRANSFER FOR ORDER '.$this->o3->number, 'reference' => 'FT9001', 'credit' => $this->e3],
        ['description' => 'SUPPLIER REFUND', 'reference' => 'R1', 'credit' => '77.00'],
        ['description' => 'POS PURCHASE', 'reference' => 'P1', 'debit' => '120.00'],
    ]));

    $l1 = lineAt($s, 6);
    expect($l1->match_kind)->toBe('transfer')->and($l1->fawran_transfer_id)->toBe($this->t1->id)->and($l1->order_id)->toBe($this->o1->id)
        ->and($l1->confidence)->toBe('high')->and($l1->score)->toBeGreaterThanOrEqual(70)
        ->and($l1->reasons)->toContain('amount_matches', 'reference_matches', 'name_matches', 'date_matches');
    $l2 = lineAt($s, 7);
    expect($l2->fawran_transfer_id)->toBe($this->t2->id)->and($l2->confidence)->toBe('high')
        ->and($l2->reasons)->toContain('amount_matches', 'order_number_in_description', 'name_matches');
    $l3 = lineAt($s, 8);
    expect($l3->match_kind)->toBe('order')->and($l3->fawran_transfer_id)->toBeNull()->and($l3->order_id)->toBe($this->o3->id)
        ->and($l3->confidence)->toBe('high')->and($l3->reasons)->toContain('amount_matches', 'order_number_in_description');
    expect(lineAt($s, 9)->match_kind)->toBeNull()->and(lineAt($s, 10)->status)->toBe('debit')
        ->and($s->fresh()->only(['lines_count', 'credits_count', 'matched_count', 'unmatched_count', 'confirmed_count']))
        ->toBe(['lines_count' => 5, 'credits_count' => 4, 'matched_count' => 3, 'unmatched_count' => 1, 'confirmed_count' => 0]);
    // Nothing is confirmed by the matching itself.
    expect($this->t1->fresh()->status)->toBe('submitted')->and($this->o3->fresh()->status)->toBe(OrderStatus::PendingPayment);
});

it('scores each clue: the amount, the order number, the bank reference, the name across Arabic and English, the date', function () {
    $s = statementMatched($this->finance, statementCsv([
        ['Date', 'Description', 'Reference', 'Sender', 'Credit'],
        // The amount and the date only: medium.
        [statementDay(), 'INWARD TRANSFER', 'Z1', '', $this->e1],
        // The bank reference written inside the description, and the sender in Arabic: the reference and the name.
        [statementDay(), 'IPP QNB77123 مقابل الطلب', '', 'سارة أحمد', $this->e2],
    ]));
    $a = lineAt($s, 2);
    expect($a->confidence)->toBe('medium')->and($a->reasons)->toBe(['amount_matches', 'date_matches'])->and($a->score)->toBe(50);
    $b = lineAt($s, 3);
    expect($b->fawran_transfer_id)->toBe($this->t2->id)->and($b->reasons)->toBe(['amount_matches', 'reference_in_description', 'name_matches', 'date_matches'])
        ->and($b->score)->toBe(95)->and($b->confidence)->toBe('high');
});

it('lowers the confidence when two transfers are as likely, and when the date is far from the transfer', function () {
    // Two customers report the same amount and the statement says nothing more.
    [$o4] = fawranPlace($this->w);
    $this->actingAs($this->w->customer);
    fawranReport($o4, ['bank_reference' => 'FT555004', 'sender_name' => 'Huda'])->assertOk();
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'INWARD TRANSFER', 'reference' => 'Y1', 'credit' => $this->e1],
        ['description' => 'FAWRAN FT555001', 'reference' => 'Y2', 'credit' => $this->e1, 'date' => statementDay(9)],
    ]));
    $tie = lineAt($s, 6);
    expect($tie->reasons)->toContain('several_candidates')->and($tie->confidence)->toBe('low');
    $late = lineAt($s, 7);
    expect($late->fawran_transfer_id)->toBe($this->t1->id)->and($late->reasons)->toContain('reference_in_description', 'before_order')
        ->and($late->confidence)->not->toBe('high');
});

it('confirms the chosen lines through FawranService: the order is paid, the line is used once, and all of it is in the audit log', function () {
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'FAWRAN TRF FROM NOOR KUWARI', 'reference' => 'FT555001', 'credit' => $this->e1],
    ]), 'QNB December.csv');
    $line = lineAt($s, 6);
    $r = $this->svc->confirm($s, $this->finance, [$line->id]);
    expect($r)->toBe(['confirmed' => [6], 'refused' => [], 'skipped' => []]);

    $t = $this->t1->fresh();
    $o = $this->o1->fresh();
    expect($t->status)->toBe('verified')->and((string) $t->received_amount)->toBe($this->e1)->and($t->reviewed_by)->toBe($this->finance->id)
        ->and($t->review_note)->toContain('QNB December.csv')->toContain('6')->toContain('FT555001')
        ->and($o->payment_status)->toBe(PS::Paid)->and($o->status)->not->toBe(OrderStatus::PendingPayment)
        ->and($line->fresh()->status)->toBe('confirmed')->and($line->fresh()->decided_by)->toBe($this->finance->id)->and($line->fresh()->result)->toBe('confirmed')
        ->and($s->fresh()->confirmed_count)->toBe(1)->and($s->fresh()->confirmed_total)->toBe($this->e1);
    expect(AuditLog::where('action', 'payment.fawran_verified')->where('actor_id', $this->finance->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'bank_statement.line_confirmed')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'bank_statement.confirmed')->exists())->toBeTrue();

    // Used once: confirming again does nothing.
    expect($this->svc->confirm($s, $this->finance, [$line->id]))->toMatchArray(['confirmed' => [], 'refused' => []])
        ->and(Payment::where('order_id', $this->o1->id)->where('status', PS::Paid->value)->count())->toBe(1);
});

it('refuses a line for less than the order, keeps it open with the reason, and confirms the others', function () {
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'FAWRAN '.$this->o1->number, 'reference' => 'S1', 'credit' => '100.00'],
        ['description' => 'IPP INWARD '.$this->o2->number, 'reference' => 'S2', 'credit' => $this->e2],
    ]));
    $short = lineAt($s, 6);
    expect($short->fawran_transfer_id)->toBe($this->t1->id)->and($short->reasons)->toContain('amount_short')->and($short->confidence)->toBe('low');
    $r = $this->svc->confirm($s, $this->finance, [$short->id, lineAt($s, 7)->id]);
    expect($r['confirmed'])->toBe([7])->and(array_keys($r['refused']))->toBe([6])
        ->and($r['refused'][6])->toBe(__('errors.fawran_amount_short', ['expected' => Money::of($this->e1)->format()]));
    expect($short->fresh()->status)->toBe('open')->and($short->fresh()->result)->toBe('refused')->and($short->fresh()->result_code)->toBe('fawran_amount_short')
        ->and($this->t1->fresh()->status)->toBe('submitted')->and($this->t2->fresh()->status)->toBe('verified');
});

it('handles more than the order as FawranService does: the order is paid its amount and finance is alerted about the difference', function () {
    $more = number_format((float) $this->e1 + 25.5, 2, '.', '');
    $s = statementMatched($this->finance, statementEnglish([['description' => 'FAWRAN FROM NOOR', 'reference' => 'FT555001', 'credit' => $more]]));
    $line = lineAt($s, 6);
    expect($line->reasons)->toContain('amount_more', 'reference_matches')->and($line->confidence)->toBe('medium');
    expect($this->svc->confirm($s, $this->finance, [$line->id])['confirmed'])->toBe([6]);
    $p = Payment::find($this->t1->payment_id);
    expect((string) $p->captured_amount)->toBe($this->e1)->and($p->metadata['fawran_overpaid']['difference'])->toBe('25.50')
        ->and(PaymentAlert::where('code', 'fawran_overpaid')->count())->toBe(1)->and((string) $this->t1->fresh()->received_amount)->toBe($more);
});

it('refuses a transfer someone already decided in the meantime', function () {
    $s = statementMatched($this->finance, statementEnglish([['description' => 'X', 'reference' => 'FT555001', 'credit' => $this->e1]]));
    app(FawranService::class)->reject($this->t1->fresh(), staffWithRole('admin'), 'not_received');
    $r = $this->svc->confirm($s, $this->finance, [lineAt($s, 6)->id]);
    expect($r['refused'][6])->toBe(__('errors.fawran_already_decided'))->and(lineAt($s, 6)->status)->toBe('open');
});

it('records the transfer for an order whose customer never reported it and confirms it in one step', function () {
    $this->o3->forceFill(['customer_name' => 'Mohammed Ali'])->save();
    $s = statementMatched($this->finance, statementCsv([
        ['Date', 'Description', 'Reference', 'Sender', 'Credit'],
        [statementDay(), 'FAWRAN '.$this->o3->number, 'FT-9001', 'محمد علي', $this->e3],
    ]));
    $line = lineAt($s, 2);
    expect($line->match_kind)->toBe('order')->and($line->reasons)->toContain('name_matches')->and($line->confidence)->toBe('high');
    expect($this->svc->confirm($s, $this->finance, [$line->id])['confirmed'])->toBe([2]);

    $t = FawranTransfer::where('order_id', $this->o3->id)->sole();
    expect($t->source)->toBe('statement')->and($t->status)->toBe('verified')->and($t->sender_name)->toBe('محمد علي')
        ->and($t->bank_reference)->toBe('FT-9001')->and($t->sender_account_hint)->toBe('')->and($t->hasReceipt())->toBeFalse()
        ->and((string) $t->received_amount)->toBe($this->e3)->and($t->reviewed_by)->toBe($this->finance->id)
        ->and($t->sent_at?->toDateString())->toBe(BusinessTime::now()->startOfDay()->utc()->toDateString())
        ->and($this->o3->fresh()->payment_status)->toBe(PS::Paid)->and($line->fresh()->fawran_transfer_id)->toBe($t->id)
        ->and(AuditLog::where('action', 'payment.fawran_recorded')->where('actor_id', $this->finance->id)->exists())->toBeTrue();
    $row = app(FawranPresenter::class)->row($t->fresh(), null, true);
    expect($row['source'])->toBe('statement')->and($row['receipt_url'])->toBeNull();
});

it('refuses to record a transfer for an order that is no longer waiting, and leaves nothing behind', function () {
    $s = statementMatched($this->finance, statementEnglish([['description' => 'FAWRAN '.$this->o3->number, 'reference' => 'F1', 'credit' => $this->e3]]));
    $this->o3->forceFill(['status' => OrderStatus::Cancelled->value])->save();
    $r = $this->svc->confirm($s, $this->finance, [lineAt($s, 6)->id]);
    expect($r['refused'][6])->toBe(__('errors.fawran_order_closed'))->and(FawranTransfer::where('order_id', $this->o3->id)->count())->toBe(0)
        ->and(lineAt($s, 6)->status)->toBe('open');
});

it('records a new attempt when the customer\'s own report had been turned down', function () {
    app(FawranService::class)->reject($this->t1->fresh(), staffWithRole('admin'), 'not_received');
    expect(Payment::find($this->t1->payment_id)->status)->toBe(PS::Failed);
    $s = statementMatched($this->finance, statementEnglish([['description' => 'FAWRAN '.$this->o1->number, 'reference' => 'F1', 'credit' => $this->e1]]));
    $line = lineAt($s, 6);
    expect($line->match_kind)->toBe('order');
    expect($this->svc->confirm($s, $this->finance, [$line->id])['confirmed'])->toBe([6]);
    $t = FawranTransfer::where('order_id', $this->o1->id)->where('status', 'verified')->sole();
    expect($t->source)->toBe('statement')->and(Payment::find($t->payment_id)->attempt)->toBe(2)->and($this->o1->fresh()->payment_status)->toBe(PS::Paid);
});

it('lets finance link an unmatched line to an order, take a suggestion away, and set aside what is not a customer payment', function () {
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'CASH DEPOSIT BRANCH', 'reference' => 'C1', 'credit' => $this->e2],
        ['description' => 'SUPPLIER REFUND', 'reference' => 'R1', 'credit' => '77.00'],
    ]));
    // The amount alone made a suggestion; finance knows better.
    $a = lineAt($s, 6);
    expect($a->fawran_transfer_id)->toBe($this->t2->id);
    $this->svc->unlink($s, $this->finance, $a->id);
    expect($a->fresh()->match_kind)->toBeNull()->and($a->fresh()->manual)->toBeTrue();
    // Matching again keeps the person's choice.
    $this->svc->rematch($s, $this->finance);
    expect($a->fresh()->match_kind)->toBeNull();

    expect($this->svc->searchOrders($this->finance, substr($this->o3->number, 2))->pluck('id')->all())->toContain($this->o3->id);
    $linked = $this->svc->link($s, $this->finance, $a->id, substr($this->o3->number, 2));
    expect($linked->match_kind)->toBe('order')->and($linked->order_id)->toBe($this->o3->id)->and($linked->manual)->toBeTrue()
        ->and(AuditLog::where('action', 'bank_statement.line_linked')->exists())->toBeTrue();
    expect(fn () => $this->svc->link($s, $this->finance, $a->id, 'AB999999'))->toThrow(DomainException::class, __('errors.bank_statement_order_not_found'));

    $b = lineAt($s, 7);
    $this->svc->setAside($s, $this->finance, $b->id, 'Supplier refund for a returned delivery');
    expect($b->fresh()->status)->toBe('not_customer')->and($b->fresh()->note)->toBe('Supplier refund for a returned delivery')
        ->and($s->fresh()->ignored_count)->toBe(1);
    expect(fn () => $this->svc->link($s, $this->finance, $b->id, $this->o3->number))->toThrow(DomainException::class);
    $this->svc->reopen($s, $this->finance, $b->id);
    expect($b->fresh()->status)->toBe('open')->and($s->fresh()->ignored_count)->toBe(0);

    // The columns can no longer change once people decided.
    expect(fn () => $this->svc->remap($s->fresh(), $this->finance))->toThrow(DomainException::class, __('errors.bank_statement_locked'));
});

it('suggests again with the reports that came in after the statement was uploaded', function () {
    [$o4] = fawranPlace($this->w, 4);
    $s = statementMatched($this->finance, statementEnglish([['description' => 'FAWRAN FROM HUDA', 'reference' => 'FT777', 'credit' => (string) $o4->fresh()->grand_total]]));
    $line = lineAt($s, 6);
    expect($line->match_kind)->toBe('order');
    $this->actingAs($this->w->customer);
    fawranReport($o4, ['bank_reference' => 'FT777', 'sender_name' => 'Huda'])->assertOk();
    $this->svc->rematch($s, $this->finance);
    expect($line->fresh()->match_kind)->toBe('transfer')->and($line->fresh()->fawran_transfer_id)->toBe(fawranLatest($o4)->id)
        ->and($line->fresh()->reasons)->toContain('reference_matches');
});

it('keeps each branch manager to the transfers of their branches and their own statements; finance sees all', function () {
    $mgrA = staffWithRole('branch_manager', $this->w->a);
    $mgrB = staffWithRole('branch_manager', $this->w->b);
    $csv = statementEnglish([['description' => 'FAWRAN FROM NOOR', 'reference' => 'FT555001', 'credit' => $this->e1]]);

    // Manager B: the transfer is at branch A, so nothing is suggested.
    $sB = statementMatched($mgrB, $csv);
    expect(lineAt($sB, 6)->match_kind)->toBeNull();
    // Linking by hand to an order of another branch: not found.
    expect(fn () => $this->svc->link($sB, $mgrB, lineAt($sB, 6)->id, $this->o1->number))->toThrow(DomainException::class, __('errors.bank_statement_order_not_found'));

    // Manager A never saw manager B's statement: the same line is not a duplicate for them.
    $sA = statementMatched($mgrA, $csv);
    expect(lineAt($sA, 6)->status)->toBe('open')->and(lineAt($sA, 6)->fawran_transfer_id)->toBe($this->t1->id);

    expect($this->svc->visible($mgrA)->pluck('id')->all())->toBe([$sA->id])
        ->and($this->svc->visible($mgrB)->pluck('id')->all())->toBe([$sB->id])
        ->and($this->svc->visible($this->finance)->count())->toBe(2)
        ->and(fn () => $this->svc->find($mgrB, $sA->id))->toThrow(DomainException::class);

    // Even with a line pointing at it, a manager of another branch cannot confirm the transfer.
    lineAt($sB, 6)->forceFill(['match_kind' => 'transfer', 'fawran_transfer_id' => $this->t1->id, 'order_id' => $this->o1->id, 'confidence' => 'high'])->save();
    $r = $this->svc->confirm($sB, $mgrB, [lineAt($sB, 6)->id]);
    expect($r['refused'][6])->toBe(__('errors.branch_forbidden'))->and($this->t1->fresh()->status)->toBe('submitted');

    expect($this->svc->confirm($sA, $mgrA, [lineAt($sA, 6)->id])['confirmed'])->toBe([6]);
    // The same credit, read in manager B's statement, can no longer pay anything: not even another order.
    lineAt($sB, 6)->forceFill(['match_kind' => 'order', 'fawran_transfer_id' => null, 'order_id' => $this->o3->id])->save();
    expect($this->svc->confirm($sB, $this->finance, [lineAt($sB, 6)->id])['refused'][6])->toBe(__('errors.bank_statement_line_used'))
        ->and(FawranTransfer::where('order_id', $this->o3->id)->count())->toBe(0);
    // Finance sees every statement: for them the same file again is all duplicates.
    expect(lineAt(statementMatched($this->finance, $csv), 6)->status)->toBe('duplicate');
    expect($this->svc->mayUse(staffWithRole('marketing_manager')))->toBeFalse();
});

it('downloads the result as CSV with the status, the order and the reasons of each line', function () {
    $s = statementMatched($this->finance, statementEnglish([
        ['description' => 'FAWRAN FROM NOOR', 'reference' => 'FT555001', 'credit' => $this->e1],
        ['description' => '=1+2', 'reference' => '@SUM', 'credit' => '5.00'],
    ]));
    $this->svc->confirm($s, $this->finance, [lineAt($s, 6)->id]);
    $rows = $this->svc->exportRows($s, $this->finance);
    expect($rows)->toHaveCount(3)->and($rows[1][7])->toBe(__('bank_statement.line_status.confirmed'))->and($rows[1][8])->toBe($this->o1->number)
        ->and($rows[1][11])->toContain(__('bank_statement.reasons.reference_matches'))
        ->and($rows[2][4])->toBe("'=1+2")->and($rows[2][5])->toBe("'@SUM")
        ->and(AuditLog::where('action', 'bank_statement.exported')->exists())->toBeTrue();
});
