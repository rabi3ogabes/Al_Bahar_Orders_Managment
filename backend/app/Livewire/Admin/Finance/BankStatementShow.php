<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Services\BankStatementService;
use App\Domain\Payments\Statements\StatementColumns;
use App\Domain\Payments\Statements\StatementText;
use App\Livewire\Admin\Concerns\InteractsWithAdmin;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One bank statement (docs/api/FAWRAN.md, "Bank statement matching"). First the columns: which one holds the date, the amounts, the description,
 * with the first lines read as a preview. Then the suggestions: every credit with the transfer or the order it most likely pays, its confidence and
 * the reasons. A person ticks what they checked and confirms (High lines are ticked for them); nothing is ever confirmed on its own. A credit nobody
 * could match can be linked to an order by its number, or set aside as not a customer payment.
 */
class BankStatementShow extends Component
{
    use InteractsWithAdmin, WithPagination;

    public const TABS = ['suggested', 'unmatched', 'confirmed', 'excluded'];

    public const PER_PAGE = 50;

    /** Reasons that speak against a suggestion (shown in amber). */
    public const AGAINST = ['amount_short', 'date_outside_window', 'before_order', 'several_candidates', 'several_lines'];

    #[Locked]
    public string $statementId;

    // ── The columns ─────────────────────────────────────────────────────────────────────────────────────────────────

    /** Changing the columns again after matching (while nothing was decided). */
    public bool $editing = false;

    public int $headerRow = 1;

    /** @var array<string, string> field => column index ('' = not in this file) */
    public array $map = [];

    public string $dateOrder = 'dmy';

    public bool $remember = true;

    // ── The results ─────────────────────────────────────────────────────────────────────────────────────────────────

    #[Url(except: 'suggested')]
    public string $tab = 'suggested';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $confidence = '';

    /** @var list<string> the lines ticked to confirm */
    public array $selected = [];

    public bool $showConfirm = false;

    public bool $confirmChecked = false;

    /** @var array{confirmed: list<int>, refused: array<int, string>, skipped: array<int, string>}|null the last confirmation's result */
    public ?array $run = null;

    public bool $showLink = false;

    public bool $showAside = false;

    #[Locked]
    public ?string $lineId = null;

    public string $orderTerm = '';

    public string $asideNote = '';

    public function mount(string $statement, BankStatementService $statements): void
    {
        abort_unless($statements->mayUse(auth()->user()), 403);
        $s = $this->attempt(fn () => $statements->find(auth()->user(), $statement));
        abort_unless($s instanceof BankStatement, 404);
        $this->statementId = $s->id;
        $this->loadColumns($s);
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'suggested';
        }
        if (! in_array($this->confidence, BankStatementLine::CONFIDENCES, true)) {
            $this->confidence = '';
        }
        if ($s->isMatched()) {
            $this->selectHigh();
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'confidence'], true)) {
            if (! in_array($this->tab, self::TABS, true)) {
                $this->tab = 'suggested';
            }
            if (! in_array($this->confidence, BankStatementLine::CONFIDENCES, true)) {
                $this->confidence = '';
            }
            $this->resetPage();
        }
    }

    // ── Columns ─────────────────────────────────────────────────────────────────────────────────────────────────────

    /** Another row holds the names: the columns are found again from it. */
    public function updatedHeaderRow(BankStatementService $statements): void
    {
        $s = $this->statement();
        $rows = $statements->rows($s, true);
        $this->headerRow = max(0, min($this->headerRow, StatementColumns::HEADER_SCAN, count($rows)));
        $this->map = $this->toForm($statements->suggest($rows, $this->headerRow, $s->bank_key));
        $this->dateOrder = $statements->guessDateOrder($s, $this->headerRow, $this->mapping()['date'] ?? null);
    }

    public function updatedMap(mixed $value, string $key): void
    {
        // One column holds one thing: picking it for a field takes it away from the field that had it.
        if ($value !== '' && $value !== null) {
            foreach ($this->map as $field => $c) {
                if ($field !== $key && (string) $c === (string) $value) {
                    $this->map[$field] = '';
                }
            }
        }
    }

    public function findMatches(BankStatementService $statements): void
    {
        $s = $this->statement();
        $done = $this->attempt(fn () => $statements->apply($s, auth()->user(), $this->mapping(), $this->headerRow, $this->dateOrder, $this->remember));
        if ($done instanceof BankStatement) {
            $this->editing = false;
            $this->run = null;
            $this->tab = $done->matched_count > $done->confirmed_count ? 'suggested' : 'unmatched';
            $this->search = '';
            $this->confidence = '';
            $this->resetPage();
            $this->selectHigh();
            $this->toast(__('bank_statement.matched_toast', ['credits' => $done->credits_count, 'suggested' => $done->matched_count]));
        }
    }

    public function editColumns(BankStatementService $statements): void
    {
        $s = $this->statement();
        $done = $this->attempt(fn () => $statements->remap($s, auth()->user()));
        if ($done instanceof BankStatement) {
            $this->editing = true;
            $this->selected = [];
            $this->run = null;
            $this->loadColumns($done);
        }
    }

    public function rematch(BankStatementService $statements): void
    {
        $s = $this->statement();
        $count = $this->attempt(fn () => $statements->rematch($s, auth()->user()));
        if (is_int($count)) {
            $this->selected = [];
            $this->selectHigh();
            $this->toast(__('bank_statement.match_again_done', ['count' => $count]));
        }
    }

    // ── Selecting and confirming ────────────────────────────────────────────────────────────────────────────────────

    /** Ticks every open line whose suggestion is High (what the page does on its own: a person still confirms). */
    public function selectHigh(): void
    {
        $high = BankStatementLine::where('bank_statement_id', $this->statementId)->where('status', BankStatementLine::OPEN)
            ->whereNotNull('match_kind')->where('confidence', 'high')->pluck('id')->all();
        $this->selected = array_values(array_unique([...$this->selectable(), ...$high]));
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function askConfirm(): void
    {
        $this->selected = $this->selectable();
        if ($this->selected === []) {
            $this->toast(__('bank_statement.nothing_selected'), 'error');

            return;
        }
        $this->confirmChecked = false;
        $this->resetValidation();
        $this->showConfirm = true;
    }

    public function confirmSelected(BankStatementService $statements): void
    {
        $s = $this->statement();
        $this->validate(['confirmChecked' => 'accepted'], ['confirmChecked.accepted' => __('bank_statement.confirm_required')]);
        $ids = $this->selectable();
        $run = $this->attempt(fn () => $statements->confirm($s, auth()->user(), $ids));
        if (! is_array($run)) {
            return;
        }
        $this->run = $run;
        $this->showConfirm = false;
        $this->selected = $this->selectable();
        $confirmed = count($run['confirmed']);
        $refused = count($run['refused']);
        $message = implode(' · ', array_filter([
            $confirmed > 0 ? __('bank_statement.run.confirmed', ['count' => $confirmed]) : null,
            $refused > 0 ? __('bank_statement.run.refused', ['count' => $refused]) : null,
            count($run['skipped']) > 0 ? __('bank_statement.run.skipped', ['count' => count($run['skipped'])]) : null,
        ]));
        $this->toast($message !== '' ? $message : __('bank_statement.nothing_selected'), $refused > 0 ? ($confirmed > 0 ? 'warning' : 'error') : 'success');
    }

    public function dismissRun(): void
    {
        $this->run = null;
    }

    // ── One line ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function askLink(string $lineId): void
    {
        $line = $this->line($lineId);
        if ($line === null || ! $line->isOpen()) {
            $this->toast(__('errors.bank_statement_line_used'), 'error');

            return;
        }
        $this->lineId = $line->id;
        $this->orderTerm = '';
        $this->showLink = true;
    }

    public function link(string $number, BankStatementService $statements): void
    {
        $s = $this->statement();
        $line = $this->attempt(fn () => $statements->link($s, auth()->user(), (string) $this->lineId, $number));
        if ($line instanceof BankStatementLine) {
            $this->showLink = false;
            $this->selected = array_values(array_diff($this->selected, [$line->id]));
            $this->toast(__('bank_statement.linked_toast', ['number' => $line->order()->value('number')]));
        }
    }

    public function unlink(string $lineId, BankStatementService $statements): void
    {
        $s = $this->statement();
        $done = $this->attempt(fn () => $statements->unlink($s, auth()->user(), $lineId), __('bank_statement.unlinked_toast'));
        if ($done instanceof BankStatementLine) {
            $this->selected = array_values(array_diff($this->selected, [$lineId]));
        }
    }

    public function askAside(string $lineId): void
    {
        $line = $this->line($lineId);
        if ($line === null || ! $line->isOpen()) {
            $this->toast(__('errors.bank_statement_line_used'), 'error');

            return;
        }
        $this->lineId = $line->id;
        $this->asideNote = '';
        $this->resetValidation();
        $this->showAside = true;
    }

    public function setAside(BankStatementService $statements): void
    {
        $s = $this->statement();
        $this->validate(['asideNote' => 'nullable|string|max:300'], [], ['asideNote' => __('bank_statement.aside_note')]);
        $done = $this->attempt(fn () => $statements->setAside($s, auth()->user(), (string) $this->lineId, $this->asideNote), __('bank_statement.aside_toast'));
        if ($done instanceof BankStatementLine) {
            $this->showAside = false;
            $this->selected = array_values(array_diff($this->selected, [$done->id]));
        }
    }

    public function reopen(string $lineId, BankStatementService $statements): void
    {
        $s = $this->statement();
        $this->attempt(fn () => $statements->reopen($s, auth()->user(), $lineId), __('bank_statement.reopened_toast'));
    }

    public function download(BankStatementService $statements): ?StreamedResponse
    {
        $s = $this->statement();

        return $s->isMatched() ? self::csv($statements, $s) : null;
    }

    /** The result CSV (with the UTF-8 mark, so Excel shows the Arabic). */
    public static function csv(BankStatementService $statements, BankStatement $statement): StreamedResponse
    {
        $rows = $statements->exportRows($statement, auth()->user());
        $name = 'bank-statement-'.$statement->created_at?->format('Ymd').'-'.substr($statement->id, 0, 8).'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── View ────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function render(BankStatementService $statements)
    {
        $s = $this->statement();
        $mapping = $s->isMatched() && ! $this->editing ? null : $this->mappingView($statements, $s);
        $results = $mapping === null ? $this->resultsView($s) : null;
        $linkOrders = $this->showLink ? $statements->searchOrders(auth()->user(), $this->orderTerm) : collect();

        return view('livewire.admin.finance.bank-statement', [
            'statement' => $s->loadMissing(['uploader:id,name']),
            'mappingStep' => $mapping,
            'results' => $results,
            'locked' => $s->isMatched() && BankStatementLine::where('bank_statement_id', $s->id)
                ->where(fn ($q) => $q->whereIn('status', [BankStatementLine::CONFIRMED, BankStatementLine::NOT_CUSTOMER])->orWhere('manual', true))->exists(),
            'linkLine' => $this->showLink && $this->lineId !== null ? $this->line($this->lineId) : null,
            'linkOrders' => $linkOrders,
            'linkReported' => $linkOrders->isEmpty() ? [] : FawranTransfer::whereIn('order_id', $linkOrders->pluck('id'))->where('status', FawranTransfer::SUBMITTED)->pluck('order_id')->all(),
            'asideLine' => $this->showAside && $this->lineId !== null ? $this->line($this->lineId) : null,
            'confirmSummary' => $this->showConfirm ? $this->summary() : null,
            'selectedSummary' => $results !== null ? $this->summary() : null,
        ])->title($s->original_name.' · '.__('bank_statement.title'));
    }

    /** @return array<string, mixed> */
    private function mappingView(BankStatementService $statements, BankStatement $s): array
    {
        $rows = $statements->rows($s, true);
        $mapping = $this->mapping();
        $headerOptions = [];
        foreach (array_slice($rows, 0, StatementColumns::HEADER_SCAN) as $i => $row) {
            $cells = array_values(array_filter(array_map(fn ($c) => StatementText::plain($c, 24), $row)));
            if ($cells !== []) {
                $headerOptions[$i + 1] = Str::limit(implode(' · ', array_slice($cells, 0, 4)), 70);
            }
        }

        return [
            'columns' => $statements->columns($rows, $this->headerRow),
            'headerOptions' => $headerOptions,
            'preview' => $this->mappingIsUsable($mapping) ? $statements->preview($s, $mapping, $this->headerRow, $this->dateOrder) : [],
            'usable' => $this->mappingIsUsable($mapping),
            'sample' => $this->sampleCells($rows),
        ];
    }

    /** @return array<string, mixed> */
    private function resultsView(BankStatement $s): array
    {
        $base = fn () => BankStatementLine::where('bank_statement_id', $s->id);
        $tabCounts = [
            'suggested' => $base()->where('status', BankStatementLine::OPEN)->whereNotNull('match_kind')->count(),
            'unmatched' => $base()->where('status', BankStatementLine::OPEN)->whereNull('match_kind')->count(),
            'confirmed' => $base()->where('status', BankStatementLine::CONFIRMED)->count(),
            'excluded' => $base()->whereIn('status', [BankStatementLine::DEBIT, BankStatementLine::INVALID, BankStatementLine::DUPLICATE, BankStatementLine::NOT_CUSTOMER])->count(),
        ];
        $q = $base()->with(['transfer:id,order_id,sender_name,bank_reference,reported_amount,status,source', 'order:id,number,customer_name,grand_total,paid_total,status,payment_status,currency',
            'decider:id,name', 'original:id,bank_statement_id,line_no', 'original.statement:id,original_name,created_at']);
        match ($this->tab) {
            'unmatched' => $q->where('status', BankStatementLine::OPEN)->whereNull('match_kind'),
            'confirmed' => $q->where('status', BankStatementLine::CONFIRMED),
            'excluded' => $q->whereIn('status', [BankStatementLine::DEBIT, BankStatementLine::INVALID, BankStatementLine::DUPLICATE, BankStatementLine::NOT_CUSTOMER]),
            default => $q->where('status', BankStatementLine::OPEN)->whereNotNull('match_kind')
                ->when($this->confidence !== '', fn ($x) => $x->where('confidence', $this->confidence)),
        };
        $term = trim(StatementText::westernDigits($this->search));
        if ($term !== '') {
            $q->where(function (Builder $x) use ($term) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term)).'%';
                $x->whereRaw('lower(description) like ?', [$like])->orWhereRaw('lower(reference) like ?', [$like])->orWhereRaw('lower(sender_name) like ?', [$like]);
                $amount = str_replace(',', '', $term);
                if (preg_match('/^\d{1,9}(\.\d{1,2})?$/', $amount) === 1) {
                    $x->orWhere('amount', Money::of($amount)->toDecimal());
                }
                $digits = preg_replace('/\D+/', '', $term) ?? '';
                if (strlen($digits) >= 3) {
                    $x->orWhereHas('order', fn ($o) => $o->where('number', 'like', '%'.$digits.'%'));
                }
            });
        }
        $order = match ($this->tab) {
            'suggested' => "CASE confidence WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END",
            'confirmed' => null,
            default => null,
        };
        if ($order !== null) {
            $q->orderByRaw($order);
        }
        $this->tab === 'confirmed' ? $q->orderByDesc('decided_at')->orderBy('line_no') : $q->orderBy('line_no');
        $page = $q->paginate(self::PER_PAGE);

        return [
            'tabCounts' => $tabCounts,
            'lines' => $page,
            'selectableOnPage' => $page->getCollection()->filter(fn (BankStatementLine $l) => $l->hasSuggestion())->pluck('id')->all(),
        ];
    }

    /** What is ticked: count, total on the statement, how many get their transfer recorded, how many are not High. */
    private function summary(): array
    {
        $ids = $this->selectable();
        if ($ids === []) {
            return ['count' => 0, 'total' => Money::zero(), 'records' => 0, 'not_high' => 0];
        }
        $row = BankStatementLine::whereIn('id', $ids)->selectRaw("count(*) as n, coalesce(sum(amount), 0) as total, count(*) filter (where match_kind = 'order') as records, count(*) filter (where confidence <> 'high') as not_high")->first();

        return [
            'count' => (int) ($row->n ?? 0), 'total' => Money::of(number_format((float) ($row->total ?? 0), 2, '.', '')),
            'records' => (int) ($row->records ?? 0), 'not_high' => (int) ($row->not_high ?? 0),
        ];
    }

    /** @return list<string> the ticked lines that can still be confirmed (open, with a suggestion, of this statement) */
    private function selectable(): array
    {
        $ids = array_values(array_filter($this->selected, fn ($id) => is_string($id) && Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }

        return BankStatementLine::where('bank_statement_id', $this->statementId)->whereIn('id', $ids)->where('status', BankStatementLine::OPEN)
            ->whereNotNull('match_kind')->pluck('id')->all();
    }

    private function statement(): BankStatement
    {
        $s = $this->attempt(fn () => app(BankStatementService::class)->find(auth()->user(), $this->statementId));
        abort_unless($s instanceof BankStatement, 404);

        return $s;
    }

    private function line(string $id): ?BankStatementLine
    {
        return Str::isUuid($id) ? BankStatementLine::where('bank_statement_id', $this->statementId)->whereKey($id)->first() : null;
    }

    private function loadColumns(BankStatement $s): void
    {
        $this->headerRow = (int) $s->header_row;
        $this->map = $this->toForm($s->mapping ?? []);
        $this->dateOrder = $s->date_order === 'mdy' ? 'mdy' : 'dmy';
    }

    /**
     * @param  array<string, int>  $mapping
     * @return array<string, string>
     */
    private function toForm(array $mapping): array
    {
        $form = [];
        foreach (StatementColumns::FIELDS as $field) {
            $form[$field] = isset($mapping[$field]) ? (string) $mapping[$field] : '';
        }

        return $form;
    }

    /** @return array<string, int> */
    private function mapping(): array
    {
        $out = [];
        foreach (StatementColumns::FIELDS as $field) {
            $v = $this->map[$field] ?? '';
            if (is_numeric($v) && (int) $v >= 0) {
                $out[$field] = (int) $v;
            }
        }

        return $out;
    }

    /** @param array<string, int> $mapping */
    private function mappingIsUsable(array $mapping): bool
    {
        return isset($mapping['date']) && (isset($mapping['credit']) || isset($mapping['amount']));
    }

    /**
     * A sample value per column (the first non-empty cell under the names), shown next to each choice.
     *
     * @param  list<list<string>>  $rows
     * @return array<int, string>
     */
    private function sampleCells(array $rows): array
    {
        $out = [];
        foreach (array_slice($rows, $this->headerRow, 40) as $row) {
            foreach ($row as $c => $cell) {
                if (! isset($out[$c]) && trim((string) $cell) !== '') {
                    $out[$c] = Str::limit((string) StatementText::plain($cell, 40), 28);
                }
            }
        }

        return $out;
    }
}
