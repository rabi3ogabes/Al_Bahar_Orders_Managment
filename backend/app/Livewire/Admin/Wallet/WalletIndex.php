<?php

namespace App\Livewire\Admin\Wallet;

use App\Domain\Identity\Models\User;
use App\Domain\Wallet\Models\WalletAccount;
use App\Domain\Wallet\Models\WalletAdjustment;
use App\Domain\Wallet\Models\WalletEntry;
use App\Domain\Wallet\Services\WalletAdjustments;
use App\Domain\Wallet\Services\WalletService;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\BusinessTime;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Finance > Customer wallets (docs/api/WALLET.md): what the business owes customers (the liability), movements by source for a period, the
 * latest movements, and manual adjustments waiting for a second admin. wallet.view to see, wallet.approve to decide.
 */
class WalletIndex extends Component
{
    use InteractsWithAdmin, WithPagination;

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public bool $showReject = false;

    #[Locked]
    public ?string $target = null;

    public string $note = '';

    public function mount(): void
    {
        abort_unless($this->canGlobally('wallet.view'), 403);
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function approve(string $id, WalletAdjustments $svc): void
    {
        abort_unless($this->canGlobally('wallet.approve'), 403);
        $this->attempt(fn () => $svc->approve(WalletAdjustment::findOrFail($id), auth()->user()), __('wallet.admin.approved_toast'));
    }

    public function askReject(string $id): void
    {
        abort_unless($this->canGlobally('wallet.approve'), 403);
        $this->target = WalletAdjustment::where('status', 'pending')->findOrFail($id)->id;
        $this->reset('note');
        $this->resetValidation();
        $this->showReject = true;
    }

    public function reject(WalletAdjustments $svc): void
    {
        abort_unless($this->canGlobally('wallet.approve'), 403);
        $this->validate(['note' => 'required|string|min:3|max:500'], [], ['note' => __('wallet.admin.reject_note')]);
        if ($this->attempt(fn () => $svc->reject(WalletAdjustment::findOrFail((string) $this->target), auth()->user(), $this->note), __('wallet.admin.rejected_toast'))) {
            $this->showReject = false;
        }
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(): array
    {
        $from = rescue(fn () => $this->from !== '' ? BusinessTime::toUtc($this->from.' 00:00') : null, report: false) ?? BusinessTime::toUtc(BusinessTime::now()->subDays(29)->startOfDay());
        $to = rescue(fn () => $this->to !== '' ? BusinessTime::toUtc($this->to.' 23:59:59') : null, report: false) ?? BusinessTime::toUtc(BusinessTime::now()->endOfDay());

        return [$from, $to];
    }

    public function render(WalletService $wallet, WalletAdjustments $adjustments)
    {
        [$from, $to] = $this->period();
        $bySource = WalletEntry::whereBetween('created_at', [$from, $to])->groupBy('source')
            ->selectRaw("source, SUM(CASE WHEN direction = 'credit' THEN amount ELSE 0 END) AS credits, SUM(CASE WHEN direction = 'debit' THEN amount ELSE 0 END) AS debits, COUNT(*) AS n")
            ->orderBy('source')->get();
        $pending = WalletAdjustment::where('status', 'pending')->with(['user:id,name', 'requester:id,name'])->orderBy('created_at')->limit(50)->get();
        $entries = WalletEntry::query()->orderByDesc('id')->paginate(25);
        $names = User::whereIn('id', $entries->getCollection()->pluck('user_id')->merge($entries->getCollection()->pluck('actor_id'))->filter()->unique())->pluck('name', 'id');
        $orders = DB::table('orders')->whereIn('id', $entries->getCollection()->pluck('order_id')->filter()->unique())->pluck('number', 'id');
        // The consistency check: every cached balance must equal the sum of its ledger (also run nightly by wallet:verify).
        $drift = count($wallet->drifted());

        return view('livewire.admin.wallet.index', [
            'enabled' => $wallet->enabled(),
            'liability' => Money::of((string) WalletAccount::sum('balance')),
            'holders' => WalletAccount::where('balance', '>', 0)->count(),
            'credited' => Money::of((string) $bySource->sum('credits')),
            'debited' => Money::of((string) $bySource->sum('debits')),
            'bySource' => $bySource,
            'pending' => $pending,
            'entries' => $entries,
            'names' => $names,
            'orders' => $orders,
            'drift' => $drift,
            'canApprove' => $this->canGlobally('wallet.approve'),
            'fromValue' => BusinessTime::local($from)?->toDateString(),
            'toValue' => BusinessTime::local($to)?->toDateString(),
            'threshold' => $adjustments->threshold(),
        ])->title(__('wallet.admin.title'));
    }
}
