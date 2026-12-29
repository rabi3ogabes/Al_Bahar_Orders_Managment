<?php

namespace App\Livewire\Admin\Trust;

use App\Domain\Identity\Models\User;
use App\Domain\Trust\Models\CustomerTrustOverride;
use App\Domain\Trust\Services\CodTrust;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Livewire\Admin\Sales\CustomerShow;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The Trust tab of a customer's page (docs/api/COD_TRUST.md): orders, refused deliveries, pickup no-shows and whether cash on delivery is
 * available; customers.edit may set the admin decision (automatic / always allow / never allow) with a reason (audited).
 */
class CustomerTrust extends Component
{
    use InteractsWithAdmin;

    #[Locked]
    public string $customerId;

    #[Locked]
    public bool $drawer = false;

    public string $mode = 'auto';

    public string $reason = '';

    public function mount(User $customer, bool $drawer = false): void
    {
        abort_unless(CustomerShow::viewableBy(auth()->user(), $customer), 403);
        $this->customerId = $customer->id;
        $this->drawer = $drawer;
        $this->mode = CustomerTrustOverride::whereKey($customer->id)->value('cod_mode') ?? 'auto';
    }

    public function save(CodTrust $trust): void
    {
        abort_unless($this->canGlobally('customers.override'), 403);
        $this->validate(['mode' => 'required|in:'.implode(',', CustomerTrustOverride::MODES), 'reason' => 'required|string|min:5|max:500'], [], ['reason' => __('admin.reason')]);
        $saved = $this->attempt(function () use ($trust) {
            $trust->setOverride(User::where('type', 'customer')->findOrFail($this->customerId), $this->mode, trim($this->reason), auth()->user());

            return true;
        }, __('cod_trust.admin.saved'));
        if ($saved) {
            $this->reason = '';
        }
    }

    public function render(CodTrust $trust)
    {
        return view('livewire.admin.trust.customer-trust', [
            's' => $trust->summary(User::findOrFail($this->customerId)),
            'enabled' => $trust->enabled(),
            'canEdit' => $this->canGlobally('customers.override'),
        ]);
    }
}
