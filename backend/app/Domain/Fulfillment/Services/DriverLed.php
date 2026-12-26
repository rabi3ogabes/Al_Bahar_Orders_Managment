<?php

namespace App\Domain\Fulfillment\Services;

use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Orders\Models\OrderFulfillment;
use App\Support\DomainException;

/**
 * "Drivers run delivery orders" (dispatch.driver_led): the delivery of a driver-led part is carried through by its driver from the moment the order is
 * confirmed, and the branch only follows it up. What makes a part driver-led is the stamp on its live delivery (deliveries.driver_led), not the switch
 * of the moment, so an order already on its way keeps behaving the same when the switch is turned off.
 *
 * The branch's own people cannot move such a part; a company-wide dispatcher (deliveries.assign on every branch: the administrators) still can.
 */
final class DriverLed
{
    public function __construct(private readonly AccessControl $access, private readonly DispatchSettings $config) {}

    public function enabled(): bool
    {
        return $this->config->driverLed();
    }

    public function isLed(OrderFulfillment $f): bool
    {
        if ($f->relationLoaded('deliveries')) {
            $live = $f->activeDelivery();

            return $live !== null && $live->driver_led && $live->status->isActive();
        }

        return Delivery::query()->where('order_fulfillment_id', $f->id)->where('driver_led', true)->whereNotIn('status', ['cancelled', 'returned'])->exists();
    }

    public function isAdmin(?User $user): bool
    {
        return $this->access->allowsGlobally($user, 'deliveries.assign');
    }

    /** @throws DomainException 409 `driver_led_branch` when a branch person tries to move a part its driver runs. */
    public function assertBranchMayAct(OrderFulfillment $f, ?User $actor): void
    {
        if ($this->isLed($f) && ! $this->isAdmin($actor)) {
            throw DomainException::make('driver_led_branch', 409);
        }
    }

    /** The same for a step on the delivery itself: the driver who has the job is never refused. */
    public function assertDriverOrAdmin(Delivery $d, User $actor): void
    {
        if ($d->driver_led && $d->driver_id !== $actor->id && ! $this->isAdmin($actor)) {
            throw DomainException::make('driver_led_branch', 409);
        }
    }
}
