<?php

namespace App\Domain\Payments\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "fawran.transfer.updated" for the BRANCH (private-branches.{branchId}, the channel the staff apps already hear "dispatch.updated" on): a customer
 * reported a Fawran transfer for one of the branch's orders, or someone confirmed or turned one down. The apps refresh their list and the count
 * (docs/api/FAWRAN.md). Sent by FawranService after the commit. No customer data and no amounts: the apps read those from the REST row, which
 * checks the person's permission.
 */
class FawranTransferUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param array{id: string, order_id: string, number: ?string, branch_id: string, status: string, attempt: ?int, submitted_at: ?string, reviewed_at: ?string, waiting: int} $payload */
    public function __construct(public readonly string $branchId, public readonly array $payload) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('branches.'.$this->branchId)];
    }

    public function broadcastAs(): string
    {
        return 'fawran.transfer.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
