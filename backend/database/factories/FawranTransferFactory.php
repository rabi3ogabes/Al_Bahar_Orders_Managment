<?php

namespace Database\Factories;

use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A reported Fawran transfer. Give it the payment attempt it belongs to: FawranTransfer::factory()->forPayment($payment)->create().
 *
 * @extends Factory<FawranTransfer>
 */
class FawranTransferFactory extends Factory
{
    protected $model = FawranTransfer::class;

    public function definition(): array
    {
        return [
            'sender_name' => fake()->name(),
            'sender_account_hint' => (string) fake()->numberBetween(1000, 9999),
            'sender_bank' => fake()->randomElement(['QNB', 'CBQ', 'Doha Bank', 'QIB', null]),
            'bank_reference' => strtoupper(fake()->bothify('FWR########')),
            'sent_at' => now()->subMinutes(5),
            'status' => FawranTransfer::SUBMITTED,
        ];
    }

    public function forPayment(Payment $payment): static
    {
        return $this->state(fn () => [
            'payment_id' => $payment->id, 'order_id' => $payment->order_id, 'user_id' => $payment->user_id,
            'branch_id' => $payment->order?->fulfillments()->orderBy('number')->value('branch_id'),
            'expected_amount' => $payment->amount, 'reported_amount' => $payment->amount,
        ]);
    }

    public function verified(): static
    {
        return $this->state(fn (array $a) => ['status' => FawranTransfer::VERIFIED, 'received_amount' => $a['expected_amount'] ?? null, 'reviewed_at' => now()]);
    }

    public function rejected(string $reason = 'not_received'): static
    {
        return $this->state(fn () => ['status' => FawranTransfer::REJECTED, 'reject_reason' => $reason, 'reviewed_at' => now()]);
    }
}
