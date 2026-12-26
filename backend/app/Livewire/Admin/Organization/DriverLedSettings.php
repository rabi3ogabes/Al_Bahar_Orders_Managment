<?php

namespace App\Livewire\Admin\Organization;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Branches\Models\BranchEmployee;
use App\Domain\Fulfillment\Models\Delivery;
use App\Domain\Fulfillment\Models\DriverProfile;
use App\Domain\Fulfillment\Services\DispatchService;
use App\Domain\Fulfillment\Services\DispatchSettings;
use App\Domain\Settings\Services\Settings;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Settings > Dispatch: the "Drivers run delivery orders" switch and the drivers who receive orders directly. Both act at once (no Save button) and are
 * audited. The switch needs settings.edit; a driver's toggle needs deliveries.assign on that driver's branch.
 */
class DriverLedSettings extends Component
{
    use InteractsWithAdmin;

    public function mount(): void
    {
        abort_unless($this->canGlobally('settings.view'), 403);
    }

    public function toggleDriverLed(Settings $settings, DispatchSettings $config): void
    {
        abort_unless($this->canGlobally('settings.edit'), 403);
        $on = ! $config->driverLed();
        $settings->set(DispatchSettings::DRIVER_LED, $on);
        $this->toast(__($on ? 'driver_led.switched_on' : 'driver_led.switched_off'));
    }

    public function togglePool(string $employeeId, AuditLogger $audit, DispatchService $dispatch): void
    {
        abort_unless($this->canGlobally('settings.view'), 403);
        $e = BranchEmployee::query()->where('is_delivery_driver', true)->where('is_active', true)->with('user')->findOrFail($employeeId);
        $this->authorizeBranch('deliveries.assign', $e->branch_id);
        $on = ! $e->direct_orders;
        $e->update(['direct_orders' => $on]);
        $audit->log('dispatch.direct_orders', $e, ['direct_orders' => ! $on], ['direct_orders' => $on], ['driver_id' => $e->user_id], branchId: $e->branch_id);
        if ($on && $e->user !== null && DriverProfile::query()->where('user_id', $e->user_id)->where('on_duty', true)->exists()) {
            rescue(fn () => $dispatch->assignWaiting($e->user), report: true);
        }
        $this->toast(__($on ? 'driver_led.pool_on' : 'driver_led.pool_off', ['name' => (string) $e->user?->name]));
    }

    /** @return Collection<int, array{id: string, name: string, branch: string, on_duty: bool, open: int, direct: bool, can: bool}> */
    private function drivers(): Collection
    {
        $rows = BranchEmployee::query()->where('is_delivery_driver', true)->where('is_active', true)->with(['user', 'branch'])->get()
            ->filter(fn (BranchEmployee $e) => $e->user?->isActive() === true);
        $ids = $rows->pluck('user_id')->unique()->values();
        $onDuty = DriverProfile::query()->whereIn('user_id', $ids)->where('on_duty', true)->pluck('user_id')->flip();
        $open = Delivery::query()->whereIn('driver_id', $ids)->whereIn('status', ['assigned', 'accepted', 'picked_up', 'out_for_delivery'])
            ->groupBy('driver_id')->selectRaw('driver_id, count(*) as n')->toBase()->pluck('n', 'driver_id');
        $ar = app()->getLocale() === 'ar';

        return $rows->map(fn (BranchEmployee $e) => [
            'id' => (string) $e->id,
            'name' => (string) $e->user?->name,
            'branch' => (string) ($ar ? ($e->branch->name_ar ?: $e->branch->name_en) : $e->branch->name_en),
            'on_duty' => $onDuty->has($e->user_id),
            'open' => (int) ($open[$e->user_id] ?? 0),
            'direct' => (bool) $e->direct_orders,
            'can' => $this->can('deliveries.assign', $e->branch_id),
        ])->sortBy([['branch', 'asc'], ['direct', 'desc'], ['name', 'asc']])->values();
    }

    public function render(DispatchSettings $config)
    {
        return view('livewire.admin.organization.driver-led-settings', [
            'on' => $config->driverLed(),
            'canEdit' => $this->canGlobally('settings.edit'),
            'drivers' => $this->drivers(),
        ]);
    }
}
