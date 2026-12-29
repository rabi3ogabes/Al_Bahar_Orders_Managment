<?php

namespace App\Livewire\Admin\Wallet;

use App\Domain\Identity\Models\User;
use App\Domain\Wallet\Models\WalletAdjustment;
use App\Domain\Wallet\Models\WalletEntry;
use App\Domain\Wallet\Services\WalletAdjustments;
use App\Domain\Wallet\Services\WalletService;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Livewire\Admin\Sales\CustomerShow;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The Wallet tab of a customer's page (docs/api/WALLET.md): balance, the ledger, a manual credit or debit with a reason (wallet.adjust; above the
 * approval amount it waits for a second admin), and the customer's adjustments waiting for approval (wallet.approve).
 */
class CustomerWallet extends Component
{
    use InteractsWithAdmin, WithPagination;

    #[Locked]
    public string $customerId;

    #[Locked]
    public bool $drawer = false;

    public array $form = ['direction' => 'credit', 'source' => 'goodwill', 'amount' => '', 'reason' => ''];

    /** One key per filled-in form: a double click posts once. */
    #[Locked]
    public string $formKey = '';

    public function mount(User $customer, bool $drawer = false): void
    {
        abort_unless(CustomerShow::viewableBy(auth()->user(), $customer) && $this->canGlobally('wallet.view'), 403);
        $this->customerId = $customer->id;
        $this->drawer = $drawer;
        $this->formKey = (string) Str::uuid();
    }

    private function customer(): User
    {
        return User::where('type', 'customer')->findOrFail($this->customerId);
    }

    public function submit(WalletAdjustments $svc): void
    {
        abort_unless($this->canGlobally('wallet.adjust'), 403);
        $data = $this->validate([
            'form.direction' => 'required|in:credit,debit',
            'form.source' => 'required|in:goodwill,correction',
            'form.amount' => ['required', 'numeric', 'min:0.01', 'max:100000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'form.reason' => 'required|string|min:5|max:500',
        ], [], ['form.amount' => __('wallet.admin.amount'), 'form.reason' => __('admin.reason')])['form'];
        $adj = $this->attempt(fn () => $svc->request($this->customer(), $data['direction'], Money::of((string) $data['amount']), trim($data['reason']), auth()->user(),
            $data['direction'] === 'credit' ? $data['source'] : 'correction', 'staff:'.$this->formKey));
        if ($adj instanceof WalletAdjustment) {
            $this->toast($adj->status === 'applied' ? __('wallet.admin.applied_toast') : __('wallet.admin.waiting_toast'));
            $this->form = ['direction' => 'credit', 'source' => 'goodwill', 'amount' => '', 'reason' => ''];
            $this->formKey = (string) Str::uuid();
            $this->dispatch('record-changed');
        }
    }

    public function approve(string $id, WalletAdjustments $svc): void
    {
        abort_unless($this->canGlobally('wallet.approve'), 403);
        $this->attempt(fn () => $svc->approve(WalletAdjustment::where('user_id', $this->customerId)->findOrFail($id), auth()->user()), __('wallet.admin.approved_toast'));
    }

    public function render(WalletService $wallet, WalletAdjustments $adjustments)
    {
        $account = $wallet->account($this->customerId);
        $ledger = WalletEntry::where('wallet_account_id', $account->id)->orderByDesc('id');

        return view('livewire.admin.wallet.customer-wallet', [
            'enabled' => $wallet->enabled(),
            'account' => $account,
            'ledger' => $this->drawer ? $ledger->limit(10)->get() : $ledger->paginate(15, pageName: 'wp'),
            'pending' => WalletAdjustment::where('user_id', $this->customerId)->where('status', 'pending')->with('requester:id,name')->orderBy('created_at')->get(),
            'canAdjust' => $this->canGlobally('wallet.adjust'),
            'canApprove' => $this->canGlobally('wallet.approve'),
            'threshold' => $adjustments->threshold(),
            'me' => auth()->id(),
        ]);
    }
}
