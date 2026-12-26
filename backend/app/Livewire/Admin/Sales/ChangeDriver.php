<?php

namespace App\Livewire\Admin\Sales;

use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Services\DeliveryService;
use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Fulfillment\Services\DriverLed;
use App\Domain\Identity\Models\User;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Change driver" for one delivery that is not finished: a button and its decision window (the branch's drivers, those who receive orders directly
 * first, each with duty state and open orders). Used by the order window, the Deliveries page and the live board. Permission deliveries.assign; on a
 * driver-led delivery only a company-wide dispatcher (see DriverLed).
 */
class ChangeDriver extends Component
{
    use InteractsWithAdmin;

    private const OPEN_STATUSES = ['pending', 'assigned', 'accepted', 'picked_up', 'out_for_delivery', 'failed', 'rescheduled'];

    #[Locked]
    public string $deliveryId;

    /** False where the page draws its own button and only wants the window (the live board). */
    #[Locked]
    public bool $trigger = true;

    public bool $showDialog = false;

    public string $driverId = '';

    public function mount(string $deliveryId, bool $trigger = true, bool $autoOpen = false): void
    {
        $this->deliveryId = $deliveryId;
        $this->trigger = $trigger;
        if ($autoOpen) {
            $this->open();
        }
    }

    private function delivery(): ?Delivery
    {
        return Delivery::query()->with(['fulfillment.order:id,number', 'driver:id,name'])->find($this->deliveryId);
    }

    private function allowed(?Delivery $d): bool
    {
        return $d !== null && $d->mode === 'internal' && in_array($d->status->value, self::OPEN_STATUSES, true)
            && $this->can('deliveries.assign', $d->branch_id) && (! $d->driver_led || app(DriverLed::class)->isAdmin(auth()->user()));
    }

    public function open(): void
    {
        abort_unless($this->allowed($this->delivery()), 403);
        $this->resetValidation();
        $this->driverId = '';
        $this->showDialog = true;
    }

    public function confirm(DeliveryService $deliveries): void
    {
        $d = $this->delivery();
        abort_unless($this->allowed($d), 403);
        $this->validate(['driverId' => 'required|uuid|exists:users,id'], [], ['driverId' => __('sales_admin.driver')]);
        $done = $this->attempt(fn () => $deliveries->changeDriver($d, User::findOrFail($this->driverId), auth()->user()), __('driver_led.changed'));
        if ($done !== null) {
            $this->showDialog = false;
            $this->dispatch('driver-changed');
            $this->dispatch('record-changed');
        }
    }

    /** @return Collection<int, array{id: string, name: string, on_duty: bool, open_jobs: int, direct: bool}> */
    private function drivers(Delivery $d, DispatchService $dispatch): Collection
    {
        $pool = $dispatch->poolIds($d->branch_id);

        return $dispatch->branchDrivers($d->branch()->firstOrFail())
            ->reject(fn (array $r) => $r['id'] === $d->driver_id)
            ->map(fn (array $r) => ['id' => (string) $r['id'], 'name' => (string) $r['name'], 'on_duty' => (bool) $r['on_duty'], 'open_jobs' => (int) $r['open_jobs'], 'direct' => $pool->contains($r['id'])])
            ->sortBy([['direct', 'desc'], ['on_duty', 'desc'], ['open_jobs', 'asc'], ['name', 'asc']])->values();
    }

    public function render(DispatchService $dispatch)
    {
        $d = $this->delivery();
        $allowed = $this->allowed($d);

        return view('livewire.admin.sales.change-driver', [
            'delivery' => $d,
            'allowed' => $allowed,
            'handover' => $d !== null && DeliveryService::goodsWithDriver($d),
            'drivers' => $allowed && $this->showDialog ? $this->drivers($d, $dispatch) : collect(),
        ]);
    }
}
