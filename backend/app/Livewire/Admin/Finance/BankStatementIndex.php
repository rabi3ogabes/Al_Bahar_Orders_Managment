<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Services\BankStatementService;
use App\Domain\Payments\Statements\StatementReader;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Match bank statement (docs/api/FAWRAN.md, "Bank statement matching"): upload the statement the bank gives (CSV or Excel), then check the columns
 * and the suggestions on the statement's own page. The history lists the statements this person sees, with their counts and the result to download.
 */
class BankStatementIndex extends Component
{
    use InteractsWithAdmin, WithFileUploads, WithPagination;

    public $file = null;

    public string $bank = '';

    public function mount(BankStatementService $statements): void
    {
        abort_unless($statements->mayUse(auth()->user()), 403);
        $this->bank = $statements->defaultBank() ?? '';
    }

    public function upload(BankStatementService $statements)
    {
        abort_unless($statements->mayUse(auth()->user()), 403);
        $this->validate([
            'file' => 'required|file|max:'.intdiv(StatementReader::MAX_BYTES, 1024),
            'bank' => 'nullable|string|max:60',
        ], ['file.max' => __('errors.bank_statement_too_large', ['max' => '5 MB'])], ['file' => __('bank_statement.file'), 'bank' => __('bank_statement.bank_label')]);
        $statement = $this->attempt(fn () => $statements->upload(auth()->user(), $this->file, $this->bank));
        $this->reset('file');
        if (! $statement instanceof BankStatement) {
            return null;
        }
        session()->flash('toast', ['type' => 'success', 'message' => __('bank_statement.uploaded_toast')]);

        return $this->redirectRoute('admin.fawran.statements.show', ['statement' => $statement->id], navigate: true);
    }

    public function download(string $id, BankStatementService $statements)
    {
        $statement = $this->attempt(fn () => $statements->find(auth()->user(), $id));
        if (! $statement instanceof BankStatement || ! $statement->isMatched()) {
            return null;
        }

        return BankStatementShow::csv($statements, $statement);
    }

    public function render(BankStatementService $statements)
    {
        $page = $statements->visible(auth()->user())->with('uploader:id,name')->orderByDesc('created_at')->orderByDesc('id')->paginate(15);

        return view('livewire.admin.finance.bank-statements', [
            'statements' => $page,
            'banks' => $statements->knownBanks(),
            'fields' => ['date', 'description', 'reference', 'credit', 'debit', 'amount', 'balance', 'sender'],
        ])->title(__('bank_statement.title'));
    }
}
