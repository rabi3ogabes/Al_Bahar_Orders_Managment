<?php

namespace App\Domain\Payments\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Support\Redactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Raises payment alerts for finance. One alert per case (the dedupe key, e.g. the SADAD transaction number): the same case seen again only
 * counts another occurrence, so a provider that retries never floods the list. Call it OUTSIDE a transaction that may roll back (or after the
 * rollback), otherwise the alert would be rolled back with it. Raising an alert never throws: it is the last line of defence.
 *
 * Severity: critical only for a customer's money (charged without an order, wrong amount, charged twice); warning for what needs a review;
 * info for the record. Too many false alarms teach people to ignore the real ones.
 */
class PaymentAlerts
{
    public const CRITICAL = [
        'charged_no_order', 'amount_mismatch', 'duplicate_charge', 'transaction_already_used', 'conflicting_result', 'processing_error', 'browser_paid_unconfirmed',
        'paid_after_cod',
        // A Fawran transfer brought more than the order costs: the difference is the customer's money and must be sent back (FawranService::verify).
        'fawran_overpaid',
    ];

    // fawran_unverified: a customer reported a Fawran transfer and nobody has checked the bank account for too long (FawranService::alert).
    public const WARNING = ['amount_unverifiable', 'order_followup_failed', 'status_api_down', 'unmatched_reference', 'fawran_unverified'];

    // fawran_overpaid_to_wallet: the difference of a Fawran overpayment went to the customer's wallet (FawranService::verify), for the record.
    public const INFO = ['invalid_checksum', 'cancelled_by_customer', 'fawran_overpaid_to_wallet'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $details */
    public function raise(string $code, string $dedupe, ?Payment $payment = null, ?string $providerReference = null, ?string $amount = null, array $details = []): ?PaymentAlert
    {
        $severity = self::severityOf($code);
        try {
            $key = mb_substr($code.':'.$dedupe, 0, 191);
            $existing = PaymentAlert::where('dedupe_key', $key)->first();
            if ($existing) {
                $existing->forceFill(['occurrences' => $existing->occurrences + 1, 'last_seen_at' => now()])->save();

                return $existing;
            }
            $alert = DB::transaction(fn () => PaymentAlert::create([
                'code' => $code, 'severity' => $severity, 'dedupe_key' => $key, 'payment_id' => $payment?->id, 'order_id' => $payment?->order_id,
                'provider_reference' => $providerReference !== null ? mb_substr($providerReference, 0, 128) : null,
                'amount' => $amount !== null && is_numeric($amount) ? $amount : null, 'details' => Redactor::redact($details) ?: null,
                'first_seen_at' => now(), 'last_seen_at' => now(),
            ]));
            $this->audit->log('payment.alert_raised', $alert, [], ['code' => $code, 'severity' => $severity, 'reference' => $providerReference]);
            if ($severity === 'critical') {
                Log::warning('payment alert', ['code' => $code, 'payment_id' => $payment?->id, 'reference' => $providerReference]);
            }

            return $alert;
        } catch (UniqueConstraintViolationException) {
            return PaymentAlert::where('dedupe_key', mb_substr($code.':'.$dedupe, 0, 191))->first();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function resolve(PaymentAlert $alert, User $by, string $note): PaymentAlert
    {
        $alert->forceFill(['resolved_at' => now(), 'resolved_by' => $by->id, 'resolution' => mb_substr(trim($note), 0, 1000)])->save();
        $this->audit->log('payment.alert_resolved', $alert, [], ['code' => $alert->code, 'note' => $note], actor: $by);

        return $alert;
    }

    public static function severityOf(string $code): string
    {
        return match (true) {
            in_array($code, self::CRITICAL, true) => 'critical',
            in_array($code, self::WARNING, true) => 'warning',
            default => 'info',
        };
    }

    public static function openCritical(): int
    {
        return PaymentAlert::whereNull('resolved_at')->where('severity', 'critical')->count();
    }
}
