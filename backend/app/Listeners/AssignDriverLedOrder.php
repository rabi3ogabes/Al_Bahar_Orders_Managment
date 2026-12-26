<?php

namespace App\Listeners;

use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use Throwable;

/**
 * "Drivers run delivery orders": the moment an order is confirmed (cash on delivery placed, or the online payment arrived) its delivery parts go to a
 * driver. Runs in the request, so the driver hears of it at once; a failure is reported and never breaks the checkout or the payment.
 * Laravel discovers it by the handle() types.
 */
class AssignDriverLedOrder
{
    public function __construct(private readonly DispatchService $dispatch) {}

    public function handle(OrderPlaced|OrderStatusChanged $event): void
    {
        if ($event instanceof OrderStatusChanged && ! ($event->from === 'pending_payment' && $event->to === 'confirmed')) {
            return;
        }
        try {
            $order = Order::find($event->orderId);
            if ($order !== null) {
                $this->dispatch->onOrderConfirmed($order);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
