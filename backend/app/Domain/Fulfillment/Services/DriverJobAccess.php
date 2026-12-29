<?php

namespace App\Domain\Fulfillment\Services;

use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Identity\Support\PermissionRegistry;

/**
 * The driver's own job, without the deliveries.edit right.
 *
 * Somebody whose branch assignment has the "delivery driver" tick-box (an active branch_employees row with is_delivery_driver) already gets that
 * branch's jobs in the driver app. This rule lets him take the driver's steps ({@see self::STEPS}) on a delivery of that branch that is assigned to
 * him (deliveries.driver_id is his id), even when nobody gave him the "Delivery Employee" role or the "Create and update deliveries" feature.
 *
 * It widens nothing else: another driver's job, a job nobody holds, a job of another branch and every dispatcher step (assign, reschedule, cancel,
 * retry-booking) still need the usual permission. Every rule of the steps themselves (status order, repeats and the Idempotency-Key, the order
 * still live, proof, cash on delivery and the payments.create check it makes) is unchanged: DeliveryService runs them for everybody alike.
 *
 * Registered as the gate {@see self::GATE} (AppServiceProvider). RequireDeliveryStepAccess asks it on the routes, DeliveryService on every step.
 */
final class DriverJobAccess
{
    public const GATE = 'workOwnDeliveryJob';

    /** The steps the driver app takes on its own job: the outbox steps (DeliveryStepReplay::ACTIONS), "I have arrived", "Return to branch" and the hand-back. */
    public const STEPS = ['accept', 'pickup', 'out-for-delivery', 'arrived', 'deliver', 'fail', 'assembly', 'return', 'decline'];

    public function __construct(private readonly AccessControl $access) {}

    /** An active staff account marked "delivery driver" on an active assignment at this branch. */
    public function isBranchDriver(User $user, string $branchId): bool
    {
        return $user->isStaff() && $user->isActive()
            && BranchEmployee::where('user_id', $user->id)->where('branch_id', $branchId)->where('is_active', true)->where('is_delivery_driver', true)->exists();
    }

    /** May this person take $step on this delivery as its driver? Only his own job, at a branch he drives for, and only a driver's step. */
    public function mayWork(User $user, Delivery $delivery, string $step): bool
    {
        return in_array($step, self::STEPS, true)
            && $delivery->driver_id !== null && $delivery->driver_id === $user->id
            && $this->isBranchDriver($user, (string) $delivery->branch_id);
    }

    /**
     * What a driver lacks at this branch of what a driver should have there ({@see PermissionRegistry::DRIVER_KEYS}, the "Delivery Employee" role).
     * Empty when he has it all, from any role. For the employee editor's and list's warning; it decides nothing about the steps above.
     *
     * @return list<string> permission keys
     */
    public function missingKeys(User $employee, string $branchId): array
    {
        return array_values(array_filter(PermissionRegistry::DRIVER_KEYS, fn (string $key) => ! $this->access->allows($employee, $key, $branchId)));
    }
}
