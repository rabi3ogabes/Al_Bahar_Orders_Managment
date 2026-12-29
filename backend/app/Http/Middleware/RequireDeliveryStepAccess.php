<?php

namespace App\Http\Middleware;

use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Services\DriverJobAccess;
use App\Domain\Identity\Services\AccessControl;
use App\Domain\Orders\Services\OpsError;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route check of a delivery step: `delivery.step:deliveries.edit` (the step is the route's {action}) or `delivery.step:deliveries.edit,arrived`.
 *
 * Passes like `permission:` when the person holds the permission at some branch (DeliveryService then checks the delivery's branch), or when he is
 * the delivery's own driver taking one of his steps (gate {@see DriverJobAccess::GATE}): the driver tick-box is enough for his own jobs. Anybody else
 * gets the same 403 as RequirePermission; a driver of that branch who tries a job that is not his is told so (`delivery_not_yours`).
 */
class RequireDeliveryStepAccess
{
    public function __construct(private readonly AccessControl $access, private readonly DriverJobAccess $jobs) {}

    public function handle(Request $request, Closure $next, string $permission, ?string $step = null): Response
    {
        $user = $request->user();
        if ($this->access->allows($user, $permission)) {
            return $next($request);
        }
        $step ??= (string) $request->route('action');
        $delivery = $request->route('delivery');
        if (! $delivery instanceof Delivery) {
            $delivery = is_string($delivery) && Str::isUuid($delivery) ? Delivery::find($delivery) : null;
        }
        if ($user !== null && $delivery !== null) {
            if (Gate::forUser($user)->allows(DriverJobAccess::GATE, [$delivery, $step])) {
                return $next($request);
            }
            if (in_array($step, DriverJobAccess::STEPS, true) && $this->jobs->isBranchDriver($user, (string) $delivery->branch_id)) {
                throw OpsError::make('delivery_not_yours', 403);
            }
        }
        abort(403, __('errors.forbidden'));
    }
}
