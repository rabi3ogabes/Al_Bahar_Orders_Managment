<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentAlert;
use App\Domain\Payments\Services\PaymentAlerts;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Livewire\Admin\Sales\Concerns\HasRecordWindow;
use App\Livewire\Admin\Sales\Concerns\PeeksAtOrder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Payment alerts: what the payment code found that a person must look at — a customer charged without an order, a wrong amount, a duplicate
 * charge, a payment SADAD never confirmed… Critical first. Each alert links to its payment (side window); finance resolves it with a note
 * after acting in SADAD's dashboard (refund, re-create the order, contact the customer). Everyone who sees payments sees the list; only
 * people allowed to override payments can resolve.
 */
class PaymentAlertIndex extends Component
{
    use HasRecordWindow, InteractsWithAdmin, PeeksAtOrder;

    #[Locked]
    #[Url(as: 'view', except: '')]
    public string $viewId = '';

    /** open | resolved | all */
    #[Url(except: 'open')]
    public string $state = 'open';

    /** '' | critical | warning | info */
    #[Url(except: '')]
    public string $severity = '';

    public bool $showResolve = false;

    #[Locked]
    public ?string $target = null;

    public string $note = '';

    public function mount(): void
    {
        abort_unless($this->can('payments.view'), 403);
        if ($this->viewId !== '') {
            $this->openView($this->viewId, quiet: true);
        }
    }

    protected function findViewable(string $id): ?Model
    {
        $payment = Payment::find($id);

        return $payment && PaymentShow::viewableBy(auth()->user(), $payment) ? $payment : null;
    }

    public function askResolve(string $id): void
    {
        abort_unless($this->can('payments.override'), 403);
        $this->target = PaymentAlert::whereNull('resolved_at')->findOrFail($id)->id;
        $this->reset('note');
        $this->resetValidation();
        $this->showResolve = true;
    }

    public function resolve(PaymentAlerts $alerts): void
    {
        abort_unless($this->can('payments.override'), 403);
        $this->validate(['note' => 'required|string|min:5|max:1000'], [], ['note' => __('finance_admin.resolution')]);
        $alert = PaymentAlert::whereNull('resolved_at')->find((string) $this->target);
        if ($alert) {
            $alerts->resolve($alert, auth()->user(), trim($this->note));
            $this->toast(__('payment_alerts.resolved_toast'));
        }
        $this->showResolve = false;
    }

    public function render()
    {
        $q = PaymentAlert::query()->with(['payment:id,order_id,amount,status,provider_reference', 'order:id,number'])
            ->when($this->state === 'open', fn ($w) => $w->whereNull('resolved_at'))
            ->when($this->state === 'resolved', fn ($w) => $w->whereNotNull('resolved_at'))
            ->when(in_array($this->severity, PaymentAlert::SEVERITIES, true), fn ($w) => $w->where('severity', $this->severity))
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")->orderByDesc('last_seen_at');
        $open = PaymentAlert::whereNull('resolved_at')->selectRaw('severity, count(*) as n')->groupBy('severity')->pluck('n', 'severity');

        return view('livewire.admin.finance.payment-alerts', [
            'alerts' => $q->limit(200)->get(),
            'open' => $open,
            'canResolve' => $this->can('payments.override'),
        ])->title(__('payment_alerts.title'));
    }
}
