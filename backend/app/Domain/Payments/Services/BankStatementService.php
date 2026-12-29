<?php

namespace App\Domain\Payments\Services;

use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\BranchScope;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\BankStatementProfile;
use App\Domain\Payments\Models\FawranTransfer;
use App\Domain\Payments\Statements\StatementColumns;
use App\Domain\Payments\Statements\StatementMatcher;
use App\Domain\Payments\Statements\StatementReader;
use App\Domain\Payments\Statements\StatementText;
use App\Domain\Payments\Statements\StatementValues;
use App\Support\BusinessTime;
use App\Support\DomainException;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Bank statement matching for Fawran transfers (docs/api/FAWRAN.md, "Bank statement matching"): finance uploads the statement the bank gives them,
 * checks which column holds what, and the system suggests which credit line pays which waiting transfer, or which order whose customer never reported
 * the transfer. A person confirms: each confirmation goes through FawranService with all its rules (less than the order's amount is refused, an
 * order already decided or closed is refused, more is handled as an overpayment), and a line is used once.
 *
 * Who: `payments.verify_transfer`. The candidates are those of the branches the person may verify; the statements a person sees are all of them for
 * someone who may verify every branch (finance), their own uploads otherwise. Every step is in the audit log.
 */
class BankStatementService
{
    public const PERMISSION = FawranService::PERMISSION;

    /** Rows shown under the columns while they are chosen. */
    public const PREVIEW_ROWS = 10;

    /** Rows read while the columns are chosen (the header and enough lines to guess and preview). */
    public const HEAD_ROWS = 300;

    /** Rows whose cells name a total or a balance carried over: not transactions. */
    private const SUMMARY = '/(^| )(total|totals|sub total|subtotal|grand total|opening balance|closing balance|balance brought forward|brought forward|carried forward|balance carried forward|statement summary|الاجمالي|اجمالي|المجموع|مجموع|رصيد افتتاحي|الرصيد الافتتاحي|رصيد ختامي|الرصيد الختامي|رصيد سابق|رصيد مرحل)( |$)/u';

    /** @var array<string, list<list<string>>> the rows read, by statement (and ":head" for the first ones only) */
    private array $rows = [];

    public function __construct(
        private readonly StatementReader $reader,
        private readonly FawranService $fawran,
        private readonly FawranSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function scope(User $user): BranchScope
    {
        return $this->fawran->scope($user);
    }

    /** May open the page at all: verifies transfers somewhere. */
    public function mayUse(User $user): bool
    {
        return ! $this->scope($user)->isEmpty();
    }

    /**
     * The statements this person sees: every one for someone who may verify at every branch (finance), only their own for a branch manager.
     *
     * @return Builder<BankStatement>
     */
    public function visible(User $user): Builder
    {
        $scope = $this->scope($user);
        $q = BankStatement::query();
        if ($scope->isEmpty()) {
            return $q->whereRaw('1 = 0');
        }

        return $scope->all ? $q : $q->where('uploaded_by', $user->id);
    }

    /** @throws DomainException bank_statement_not_found (404) */
    public function find(User $user, string $id): BankStatement
    {
        $statement = Str::isUuid($id) ? $this->visible($user)->whereKey($id)->first() : null;
        if ($statement === null) {
            throw DomainException::make('bank_statement_not_found', 404);
        }

        return $statement;
    }

    /** The bank named in the Fawran settings, offered when nothing else was typed. */
    public function defaultBank(): ?string
    {
        return $this->settings->bankName();
    }

    /** @return list<string> the banks whose columns are remembered */
    public function knownBanks(): array
    {
        return BankStatementProfile::query()->orderBy('bank_name')->limit(50)->pluck('bank_name')->all();
    }

    /**
     * Keeps the file on the private disk, reads it, finds the row with the column names and the columns (those remembered for this bank first), and
     * answers the statement waiting for the person to check them.
     *
     * @throws DomainException bank_statement_type | bank_statement_too_large | bank_statement_xls | bank_statement_ods | bank_statement_unreadable | bank_statement_empty | bank_statement_too_many_rows
     */
    public function upload(User $staff, UploadedFile $file, string $bankName): BankStatement
    {
        if (! $this->mayUse($staff)) {
            throw DomainException::make('branch_forbidden', 403);
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'txt', 'tsv', 'xlsx', 'xls', 'ods'], true)) {
            throw DomainException::make('bank_statement_type');
        }
        if ((int) $file->getSize() > StatementReader::MAX_BYTES) {
            throw DomainException::make('bank_statement_too_large', 422, ['max' => '5 MB']);
        }
        $path = (string) $file->getRealPath();
        $table = $this->reader->read($path, (string) $file->getClientOriginalName());
        $bank = StatementText::plain($bankName, 60) ?? $this->defaultBank() ?? 'Bank';
        $key = $this->bankKey($bank);
        $headerRow = $this->headerRow($table['rows'], $key);
        $mapping = $this->suggest($table['rows'], $headerRow, $key);
        $dateOrder = StatementValues::guessOrder($this->column($table['rows'], $headerRow, $mapping['date'] ?? null));

        $id = (string) Str::uuid();
        $disk = $this->disk();
        $stored = 'bank-statements/'.$id.'/'.Str::random(40).'.'.$table['format'];
        $bytes = (string) file_get_contents($path);
        Storage::disk($disk)->put($stored, $bytes);
        try {
            $statement = new BankStatement;
            $statement->forceFill([
                'id' => $id, 'uploaded_by' => $staff->id, 'bank_name' => $bank, 'bank_key' => $key,
                'original_name' => StatementText::plain(basename((string) $file->getClientOriginalName()), 255) ?? 'statement.'.$table['format'],
                'file_disk' => $disk, 'file_path' => $stored, 'file_hash' => hash('sha256', $bytes), 'file_bytes' => strlen($bytes),
                'format' => $table['format'], 'encoding' => $table['encoding'], 'delimiter' => $table['delimiter'] === "\t" ? 'tab' : $table['delimiter'],
                'header_row' => $headerRow, 'mapping' => $mapping, 'date_order' => $dateOrder, 'status' => BankStatement::MAPPING,
            ])->save();
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($stored);
            throw $e;
        }
        $this->rows[$id] = $table['rows'];
        $earlier = BankStatement::where('file_hash', $statement->file_hash)->whereKeyNot($id)->exists();
        $this->audit->log('bank_statement.uploaded', $statement, [], [
            'bank' => $bank, 'file' => $statement->original_name, 'format' => $statement->format, 'rows' => count($table['rows']),
            'encoding' => $statement->encoding, 'same_file_as_earlier' => $earlier,
        ], [], actor: $staff);

        return $statement;
    }

    /**
     * The rows of the statement's file, read again from the private disk; $head: only the first rows (enough to choose the columns).
     *
     * @return list<list<string>>
     */
    public function rows(BankStatement $statement, bool $head = false): array
    {
        $key = $statement->id.($head ? ':head' : '');
        if (isset($this->rows[$statement->id])) {
            return $head ? array_slice($this->rows[$statement->id], 0, self::HEAD_ROWS) : $this->rows[$statement->id];
        }
        if (isset($this->rows[$key])) {
            return $this->rows[$key];
        }
        $disk = Storage::disk($statement->file_disk);
        if (! $disk->exists($statement->file_path)) {
            throw DomainException::make('bank_statement_unreadable');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'bst');
        if ($tmp === false) {
            throw DomainException::make('bank_statement_unreadable');
        }
        try {
            file_put_contents($tmp, (string) $disk->get($statement->file_path));

            return $this->rows[$key] = $this->reader->read($tmp, $statement->original_name, $head ? self::HEAD_ROWS : null)['rows'];
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * The column names (or letters when the file has none) and how wide the table is.
     *
     * @param  list<list<string>>  $rows
     * @return list<array{index: int, letter: string, name: string}>
     */
    public function columns(array $rows, int $headerRow): array
    {
        $headers = $headerRow > 0 ? ($rows[$headerRow - 1] ?? []) : [];
        $width = count($headers);
        foreach (array_slice($rows, $headerRow, 200) as $row) {
            $width = max($width, count($row));
        }
        $out = [];
        for ($c = 0; $c < min($width, StatementReader::MAX_COLUMNS); $c++) {
            $out[] = ['index' => $c, 'letter' => $this->letter($c), 'name' => StatementText::plain($headers[$c] ?? null, 60) ?? ''];
        }

        return $out;
    }

    /**
     * The row with the column names: the one that has most of the names remembered for this bank, else the one naming the date and an amount.
     *
     * @param  list<list<string>>  $rows
     */
    public function headerRow(array $rows, ?string $bankKey = null): int
    {
        $profile = $bankKey !== null ? BankStatementProfile::where('bank_key', $bankKey)->first() : null;
        $labels = $profile !== null ? array_values(array_filter(array_map(fn ($c) => (string) ($c['label'] ?? ''), $profile->mapping))) : [];
        if (count($labels) >= 2) {
            foreach (array_slice($rows, 0, StatementColumns::HEADER_SCAN) as $i => $row) {
                $keys = array_map(fn ($h) => StatementColumns::key($h), $row);
                if (count(array_intersect($labels, $keys)) >= max(2, (int) ceil(count($labels) / 2))) {
                    return $i + 1;
                }
            }
        }

        return StatementColumns::headerRow($rows);
    }

    /**
     * The columns for a header row: those remembered for the bank, matched by their names, then what the names and the content give away.
     *
     * @param  list<list<string>>  $rows
     * @return array<string, int>
     */
    public function suggest(array $rows, int $headerRow, ?string $bankKey = null): array
    {
        $headers = $headerRow > 0 ? ($rows[$headerRow - 1] ?? []) : [];
        $sample = array_values(array_filter(array_slice($rows, $headerRow, 60), fn ($r) => $r !== []));
        $mapping = [];
        $profile = $bankKey !== null ? BankStatementProfile::where('bank_key', $bankKey)->first() : null;
        if ($profile !== null) {
            $labels = array_map(fn ($h) => StatementColumns::key($h), $headers);
            foreach ($profile->mapping as $field => $col) {
                if (! in_array($field, StatementColumns::FIELDS, true)) {
                    continue;
                }
                $label = (string) ($col['label'] ?? '');
                $at = $label !== '' ? array_search($label, $labels, true) : false;
                if ($at !== false) {
                    $mapping[$field] = (int) $at;
                } elseif ($label === '' && $headers === [] && isset($col['index'])) {
                    $mapping[$field] = (int) $col['index'];
                }
            }
        }
        foreach (StatementColumns::detect($headers, $sample) as $field => $c) {
            if (! isset($mapping[$field]) && ! in_array($c, $mapping, true)) {
                $mapping[$field] = $c;
            }
        }
        ksort($mapping);

        return $mapping;
    }

    /** The way dates such as 03/04/2026 are written in the chosen date column. */
    public function guessDateOrder(BankStatement $statement, int $headerRow, ?int $dateColumn): string
    {
        return StatementValues::guessOrder($this->column($this->rows($statement, true), $headerRow, $dateColumn));
    }

    /**
     * The first lines as they would be read with these columns, for the person to check before matching.
     *
     * @param  array<string, int>  $mapping
     * @return list<array<string, mixed>>
     */
    public function preview(BankStatement $statement, array $mapping, int $headerRow, string $dateOrder): array
    {
        $out = [];
        foreach ($this->rows($statement, true) as $i => $row) {
            if ($i < $headerRow || $row === []) {
                continue;
            }
            $line = $this->parse($row, $mapping, $dateOrder);
            if ($line === null) {
                continue;
            }
            $out[] = ['row' => $i + 1] + $line;
            if (count($out) >= self::PREVIEW_ROWS) {
                break;
            }
        }

        return $out;
    }

    /**
     * Reads every line with the chosen columns, marks the debits, the lines that cannot be read and those already seen (in this file or an earlier
     * one), suggests a match for each credit, and keeps the columns for the bank when asked to. Nothing is confirmed here.
     *
     * @param  array<string, int|string|null>  $mapping
     *
     * @throws DomainException bank_statement_mapping | bank_statement_mapping_twice | bank_statement_no_lines | bank_statement_locked
     */
    public function apply(BankStatement $statement, User $staff, array $mapping, int $headerRow, string $dateOrder, bool $remember): BankStatement
    {
        $rows = $this->rows($statement);
        $mapping = $this->cleanMapping($mapping, count($this->columns($rows, $headerRow)));
        $headerRow = max(0, min($headerRow, StatementColumns::HEADER_SCAN, count($rows)));
        $dateOrder = $dateOrder === 'mdy' ? 'mdy' : 'dmy';

        $lines = [];
        $now = now();
        foreach ($rows as $i => $row) {
            if ($i < $headerRow || $row === []) {
                continue;
            }
            $parsed = $this->parse($row, $mapping, $dateOrder);
            if ($parsed === null) {
                continue;
            }
            $lines[] = $this->lineRow($statement, $i + 1, $row, $parsed, $now);
        }
        if ($lines === []) {
            throw DomainException::make('bank_statement_no_lines');
        }

        DB::transaction(function () use ($statement, $staff, $mapping, $headerRow, $dateOrder, $remember, $lines, $rows) {
            $locked = BankStatement::whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if ($this->decided($locked)) {
                throw DomainException::make('bank_statement_locked', 409);
            }
            BankStatementLine::where('bank_statement_id', $statement->id)->delete();
            $this->markDuplicates($statement, $staff, $lines);
            foreach (array_chunk($lines, 500) as $chunk) {
                DB::table('bank_statement_lines')->insert($chunk);
            }
            $statement->forceFill(['mapping' => $mapping, 'header_row' => $headerRow, 'date_order' => $dateOrder, 'status' => BankStatement::MATCHED,
                'matched_by' => $staff->id, 'matched_at' => now()])->save();
            $suggested = $this->suggestFor($statement, $staff, BankStatementLine::where('bank_statement_id', $statement->id)->where('status', BankStatementLine::OPEN)->get());
            $this->recount($statement);
            if ($remember) {
                $this->remember($statement, $staff, $mapping, $headerRow > 0 ? ($rows[$headerRow - 1] ?? []) : [], $dateOrder);
            }
            $this->audit->log('bank_statement.matched', $statement, [], [
                'mapping' => $this->describeMapping($mapping, $rows, $headerRow), 'header_row' => $headerRow, 'date_order' => $dateOrder,
                'lines' => $statement->lines_count, 'credits' => $statement->credits_count, 'suggested' => $suggested,
                'duplicates' => $statement->duplicates_count, 'unreadable' => $statement->invalid_count, 'remembered' => $remember,
            ], [], actor: $staff);
        });

        return $statement->refresh();
    }

    /** Back to choosing the columns: only while no line was confirmed, set aside or linked by hand. */
    public function remap(BankStatement $statement, User $staff): BankStatement
    {
        DB::transaction(function () use ($statement, $staff) {
            $locked = BankStatement::whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if ($this->decided($locked)) {
                throw DomainException::make('bank_statement_locked', 409);
            }
            BankStatementLine::where('bank_statement_id', $statement->id)->delete();
            $statement->forceFill(['status' => BankStatement::MAPPING, 'matched_by' => null, 'matched_at' => null])->save();
            $this->recount($statement);
            $this->audit->log('bank_statement.columns_reopened', $statement, [], [], [], actor: $staff);
        });

        return $statement->refresh();
    }

    /** Suggests again for the open lines nobody linked by hand (new reports may have come in since). */
    public function rematch(BankStatement $statement, User $staff): int
    {
        return DB::transaction(function () use ($statement, $staff) {
            BankStatement::whereKey($statement->id)->lockForUpdate()->firstOrFail();
            $lines = BankStatementLine::where('bank_statement_id', $statement->id)->where('status', BankStatementLine::OPEN)->where('manual', false)->get();
            $count = $this->suggestFor($statement, $staff, $lines);
            $this->recount($statement);
            $this->audit->log('bank_statement.rematched', $statement, [], ['lines' => $lines->count(), 'suggested' => $count], [], actor: $staff);

            return $count;
        });
    }

    /**
     * Confirms the chosen lines, one by one: a waiting transfer is confirmed for the amount on the statement; an order whose customer never reported
     * the transfer gets the report recorded and confirmed in one step. Each goes through FawranService and all its rules; one refused line does not stop
     * the others. A line is used once.
     *
     * @param  list<string>  $lineIds
     * @return array{confirmed: list<int>, refused: array<int, string>, skipped: array<int, string>}
     */
    public function confirm(BankStatement $statement, User $staff, array $lineIds): array
    {
        $result = ['confirmed' => [], 'refused' => [], 'skipped' => []];
        $ids = array_values(array_unique(array_filter($lineIds, fn ($id) => is_string($id) && Str::isUuid($id))));
        $lines = BankStatementLine::where('bank_statement_id', $statement->id)->whereIn('id', $ids)->orderBy('line_no')->get();
        foreach ($lines as $line) {
            if (! $line->hasSuggestion()) {
                $result['skipped'][$line->line_no] = __($line->isOpen() ? 'bank_statement.skip.no_suggestion' : 'bank_statement.skip.not_open');

                continue;
            }
            try {
                try {
                    $this->confirmLine($statement, $line, $staff);
                } catch (UniqueConstraintViolationException) {
                    // Two people confirming the same credit (or the same transfer) at the same moment: the second is refused, nothing of it is kept.
                    throw DomainException::make('bank_statement_line_used', 409);
                }
                $result['confirmed'][] = $line->line_no;
            } catch (DomainException $e) {
                $result['refused'][$line->line_no] = $e->getMessage();
                BankStatementLine::whereKey($line->id)->where('status', BankStatementLine::OPEN)->update([
                    'result' => 'refused', 'result_code' => Str::limit($e->errorCode, 48, ''), 'result_message' => Str::limit($e->getMessage(), 300, ''), 'updated_at' => now(),
                ]);
            }
        }
        $this->recount($statement);
        $this->audit->log('bank_statement.confirmed', $statement, [], [
            'confirmed' => $result['confirmed'], 'refused' => array_keys($result['refused']), 'skipped' => array_keys($result['skipped']),
        ], [], actor: $staff);

        return $result;
    }

    /** Links a credit line to an order a person found by its number: its waiting transfer, or the order itself when nothing was reported. */
    public function link(BankStatement $statement, User $staff, string $lineId, string $number): BankStatementLine
    {
        $line = $this->openLine($statement, $lineId);
        $order = $this->orderByNumber($staff, $number);
        $transfer = FawranTransfer::where('order_id', $order->id)->where('status', FawranTransfer::SUBMITTED)->first();
        if ($transfer === null && ($order->status !== OrderStatus::PendingPayment || $order->payment_status->isSettled())) {
            throw DomainException::make('bank_statement_order_not_waiting');
        }
        $assessed = app(StatementMatcher::class)->assess($line, $transfer, $order);
        DB::transaction(function () use ($statement, $line, $order, $transfer, $assessed, $staff) {
            // The order (or its transfer) is suggested on one line only.
            BankStatementLine::where('bank_statement_id', $statement->id)->where('status', BankStatementLine::OPEN)->whereKeyNot($line->id)
                ->where(fn ($q) => $transfer !== null ? $q->where('fawran_transfer_id', $transfer->id) : $q->where('order_id', $order->id)->whereNull('fawran_transfer_id'))
                ->update(['match_kind' => null, 'fawran_transfer_id' => null, 'order_id' => null, 'score' => null, 'confidence' => null, 'reasons' => null, 'updated_at' => now()]);
            $line->forceFill([
                'match_kind' => $transfer !== null ? BankStatementLine::KIND_TRANSFER : BankStatementLine::KIND_ORDER, 'fawran_transfer_id' => $transfer?->id,
                'order_id' => $order->id, 'score' => $assessed['score'], 'confidence' => $assessed['confidence'], 'reasons' => $assessed['reasons'], 'manual' => true,
                'result' => null, 'result_code' => null, 'result_message' => null,
            ])->save();
            $this->recount($statement);
            $this->audit->log('bank_statement.line_linked', $line, [], ['order' => $order->number, 'transfer_id' => $transfer?->id, 'score' => $assessed['score']],
                ['statement_id' => $statement->id, 'line' => $line->line_no], actor: $staff);
        });

        return $line;
    }

    /** Takes the suggestion away from a line (a person says it is wrong); matching again leaves the line alone. */
    public function unlink(BankStatement $statement, User $staff, string $lineId): BankStatementLine
    {
        $line = $this->openLine($statement, $lineId);
        $old = ['order_id' => $line->order_id, 'transfer_id' => $line->fawran_transfer_id];
        $line->forceFill(['match_kind' => null, 'fawran_transfer_id' => null, 'order_id' => null, 'score' => null, 'confidence' => null, 'reasons' => null,
            'manual' => true, 'result' => null, 'result_code' => null, 'result_message' => null])->save();
        $this->recount($statement);
        $this->audit->log('bank_statement.line_unlinked', $line, $old, [], ['statement_id' => $statement->id, 'line' => $line->line_no], actor: $staff);

        return $line;
    }

    /** "Not a customer payment" (a refund from a supplier, a transfer between the company's accounts): set aside, never matched. */
    public function setAside(BankStatement $statement, User $staff, string $lineId, ?string $note): BankStatementLine
    {
        $line = $this->openLine($statement, $lineId);
        $line->forceFill(['status' => BankStatementLine::NOT_CUSTOMER, 'note' => StatementText::plain($note, 300), 'match_kind' => null, 'fawran_transfer_id' => null,
            'order_id' => null, 'score' => null, 'confidence' => null, 'reasons' => null, 'decided_by' => $staff->id, 'decided_at' => now(),
            'result' => null, 'result_code' => null, 'result_message' => null])->save();
        $this->recount($statement);
        $this->audit->log('bank_statement.line_set_aside', $line, [], ['note' => $line->note], ['statement_id' => $statement->id, 'line' => $line->line_no], actor: $staff);

        return $line;
    }

    /** Undoes "not a customer payment": the line waits again, with a fresh suggestion. */
    public function reopen(BankStatement $statement, User $staff, string $lineId): BankStatementLine
    {
        $line = BankStatementLine::where('bank_statement_id', $statement->id)->whereKey($lineId)->where('status', BankStatementLine::NOT_CUSTOMER)->first();
        if ($line === null) {
            throw DomainException::make('bank_statement_line_used', 409);
        }
        DB::transaction(function () use ($statement, $staff, $line) {
            $line->forceFill(['status' => BankStatementLine::OPEN, 'note' => null, 'decided_by' => null, 'decided_at' => null, 'manual' => false])->save();
            $this->suggestFor($statement, $staff, collect([$line]));
            $this->recount($statement);
            $this->audit->log('bank_statement.line_reopened', $line, [], [], ['statement_id' => $statement->id, 'line' => $line->line_no], actor: $staff);
        });

        return $line->refresh();
    }

    /**
     * Orders a person may link a line to, found by their number (the order number with or without "AB").
     *
     * @return Collection<int, Order>
     */
    public function searchOrders(User $staff, string $term): Collection
    {
        $digits = preg_replace('/\D+/', '', StatementText::westernDigits($term)) ?? '';
        if (strlen($digits) < 3) {
            return collect();
        }
        $scope = $this->scope($staff);

        return Order::query()->where('payment_method', FawranService::METHOD)->where('number', 'like', '%'.$digits.'%')
            ->when(! $scope->all, fn (Builder $q) => $q->whereExists(fn ($f) => $scope->apply(
                $f->selectRaw('1')->from('order_fulfillments')->whereColumn('order_fulfillments.order_id', 'orders.id'), 'order_fulfillments.branch_id')))
            ->orderByDesc('placed_at')->limit(8)->get(['id', 'number', 'customer_name', 'grand_total', 'paid_total', 'status', 'payment_status', 'placed_at', 'currency']);
    }

    /**
     * The result of the matching as a CSV (UTF-8 with its mark, so Excel shows the Arabic), one row per line read; text that a spreadsheet would run
     * as a formula gets a quote in front of it.
     *
     * @return list<list<string>>
     */
    public function exportRows(BankStatement $statement, User $staff): array
    {
        $this->audit->log('bank_statement.exported', $statement, [], [], [], actor: $staff);
        $out = [[
            __('bank_statement.csv.line'), __('bank_statement.csv.date'), __('bank_statement.csv.direction'), __('bank_statement.csv.amount'),
            __('bank_statement.csv.description'), __('bank_statement.csv.reference'), __('bank_statement.csv.sender'), __('bank_statement.csv.status'),
            __('bank_statement.csv.order'), __('bank_statement.csv.confidence'), __('bank_statement.csv.score'), __('bank_statement.csv.reasons'),
            __('bank_statement.csv.result'), __('bank_statement.csv.decided_by'), __('bank_statement.csv.decided_at'),
        ]];
        BankStatementLine::where('bank_statement_id', $statement->id)->with(['order:id,number', 'decider:id,name'])->orderBy('line_no')
            ->chunk(500, function ($lines) use (&$out) {
                foreach ($lines as $l) {
                    $out[] = array_map(fn ($v) => $this->safe((string) $v), [
                        $l->line_no, $l->booked_on?->format('Y-m-d').($l->has_time && $l->booked_at ? ' '.BusinessTime::local($l->booked_at)?->format('H:i') : ''),
                        $l->direction !== null ? __('bank_statement.direction.'.$l->direction) : '', $l->amount ?? '',
                        $l->description ?? '', $l->reference ?? '', $l->sender_name ?? '', __('bank_statement.line_status.'.$l->status),
                        $l->order?->number ?? '', $l->confidence !== null ? __('bank_statement.confidence.'.$l->confidence) : '', $l->score ?? '',
                        implode('; ', array_map(fn ($r) => __('bank_statement.reasons.'.$r), $l->reasons ?? [])),
                        $l->status === BankStatementLine::NOT_CUSTOMER ? (string) $l->note : (string) ($l->result_message ?? ($l->result !== null ? __('bank_statement.result.'.$l->result) : '')),
                        $l->decider?->name ?? '', $l->decided_at !== null ? BusinessTime::local($l->decided_at)?->format('Y-m-d H:i') : '',
                    ]);
                }
            });

        return $out;
    }

    /** Recomputes the counts the history shows. */
    public function recount(BankStatement $statement): void
    {
        $by = BankStatementLine::where('bank_statement_id', $statement->id)
            ->selectRaw("status, count(*) as n, count(*) filter (where match_kind is not null) as suggested, count(*) filter (where direction = 'credit') as credits, coalesce(sum(amount), 0) as total")
            ->groupBy('status')->get()->keyBy('status');
        $n = fn (string $s, string $col = 'n') => (int) ($by[$s]->{$col} ?? 0);
        // Plain row (no model): the two aggregates are not attributes of a line.
        $period = BankStatementLine::where('bank_statement_id', $statement->id)->whereNotNull('booked_on')->toBase()->selectRaw('min(booked_on) as f, max(booked_on) as t')->first();
        $statement->forceFill([
            'lines_count' => (int) $by->sum('n'), 'credits_count' => (int) $by->sum('credits'),
            'matched_count' => $n(BankStatementLine::OPEN, 'suggested') + $n(BankStatementLine::CONFIRMED),
            'confirmed_count' => $n(BankStatementLine::CONFIRMED), 'unmatched_count' => $n(BankStatementLine::OPEN) - $n(BankStatementLine::OPEN, 'suggested'),
            'duplicates_count' => $n(BankStatementLine::DUPLICATE), 'ignored_count' => $n(BankStatementLine::NOT_CUSTOMER), 'invalid_count' => $n(BankStatementLine::INVALID),
            'confirmed_total' => Money::of(number_format((float) ($by[BankStatementLine::CONFIRMED]->total ?? 0), 2, '.', ''))->toDecimal(),
            'period_from' => $period?->f, 'period_to' => $period?->t,
        ])->save();
    }

    /** One line through FawranService, the line marked used inside the same transaction. */
    private function confirmLine(BankStatement $statement, BankStatementLine $line, User $staff): void
    {
        $note = __('bank_statement.note', ['file' => $statement->original_name, 'line' => $line->line_no, 'date' => $line->booked_on?->format('Y-m-d') ?? '-',
            'amount' => Money::of((string) $line->amount)->format(), 'reference' => $line->reference ?? '-']);
        $expectTransfer = $line->fawran_transfer_id;
        $expectOrder = $line->order_id;
        $usedElsewhere = fn (BankStatementLine $l) => $l->fingerprint !== null
            && BankStatementLine::where('fingerprint', $l->fingerprint)->where('status', BankStatementLine::CONFIRMED)->whereKeyNot($l->id)->exists();
        if (! $line->isOpen() || $usedElsewhere($line)) {
            throw DomainException::make('bank_statement_line_used', 409);
        }
        $within = function (FawranTransfer $t) use ($line, $staff, $expectTransfer, $expectOrder, $statement, $usedElsewhere) {
            $l = BankStatementLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($l->status !== BankStatementLine::OPEN || $l->fawran_transfer_id !== $expectTransfer || $l->order_id !== $expectOrder) {
                throw DomainException::make('bank_statement_line_used', 409);
            }
            // The same credit read in another statement (by someone else) and confirmed there in the meantime.
            if ($usedElsewhere($l)) {
                throw DomainException::make('bank_statement_line_used', 409);
            }
            $l->forceFill(['status' => BankStatementLine::CONFIRMED, 'fawran_transfer_id' => $t->id, 'order_id' => $t->order_id, 'decided_by' => $staff->id,
                'decided_at' => now(), 'result' => 'confirmed', 'result_code' => null, 'result_message' => null])->save();
            $this->audit->log('bank_statement.line_confirmed', $l, [], [
                'kind' => $l->match_kind, 'transfer_id' => $t->id, 'amount' => $l->amount, 'confidence' => $l->confidence, 'score' => $l->score,
            ], ['statement_id' => $statement->id, 'line' => $l->line_no], branchId: $t->branch_id, actor: $staff);
        };
        if ($line->match_kind === BankStatementLine::KIND_TRANSFER) {
            $transfer = $line->fawran_transfer_id !== null ? FawranTransfer::find($line->fawran_transfer_id) : null;
            if ($transfer === null) {
                throw DomainException::make('bank_statement_order_not_waiting');
            }
            $this->fawran->verify($transfer, $staff, (string) $line->amount, $note, $within);

            return;
        }
        $order = $line->order_id !== null ? Order::find($line->order_id) : null;
        if ($order === null) {
            throw DomainException::make('bank_statement_order_not_waiting');
        }
        $this->fawran->recordFromStatement($order, $staff, [
            'sender_name' => $line->sender_name ?? StatementText::plain($line->description, 120), 'bank_reference' => $line->reference,
            'sent_at' => $line->booked_at,
        ], (string) $line->amount, $note, $within);
    }

    /**
     * Suggestions for these open lines, keeping away from what other open lines of the statement already carry. Answers how many got one.
     *
     * @param  Collection<int, BankStatementLine>  $lines
     */
    private function suggestFor(BankStatement $statement, User $staff, Collection $lines): int
    {
        if ($lines->isEmpty()) {
            return 0;
        }
        $taken = [];
        BankStatementLine::where('bank_statement_id', $statement->id)->where('status', BankStatementLine::OPEN)->whereNotNull('match_kind')
            ->whereNotIn('id', $lines->pluck('id'))->get(['fawran_transfer_id', 'order_id', 'match_kind'])
            ->each(function ($l) use (&$taken) {
                $taken[$l->match_kind === BankStatementLine::KIND_TRANSFER ? 'transfer:'.$l->fawran_transfer_id : 'order:'.$l->order_id] = true;
            });
        $suggestions = app(StatementMatcher::class)->match($lines->filter(fn ($l) => $l->direction === 'credit'), $this->scope($staff), $taken);
        $count = 0;
        foreach ($lines as $line) {
            $s = $suggestions[$line->id] ?? null;
            $count += $s !== null ? 1 : 0;
            $line->forceFill([
                'match_kind' => $s['kind'] ?? null, 'fawran_transfer_id' => $s['transfer_id'] ?? null, 'order_id' => $s['order_id'] ?? null,
                'score' => $s['score'] ?? null, 'confidence' => $s['confidence'] ?? null, 'reasons' => $s['reasons'] ?? null,
            ]);
            if ($line->isDirty()) {
                $line->save();
            }
        }

        return $count;
    }

    /**
     * One row of the file as a statement line: null for what is not a transaction (empty rows, titles, totals, a repeated header).
     *
     * @param  list<string>  $row
     * @param  array<string, int>  $mapping
     * @return array<string, mixed>|null
     */
    private function parse(array $row, array $mapping, string $dateOrder): ?array
    {
        $get = fn (string $f): string => isset($mapping[$f]) ? trim((string) ($row[$mapping[$f]] ?? '')) : '';
        if (implode('', $row) === '') {
            return null;
        }
        $dateCell = $get('date');
        $date = StatementValues::date($dateCell, $dateOrder);
        [$amount, $direction, $amountText] = $this->money($get, $mapping);
        $text = StatementText::fold(implode(' ', $row));
        $summary = preg_match(self::SUMMARY, $text) === 1;
        if ($date === null && $amountText === '') {
            return null;
        }
        if ($summary && ($date === null || $amount === null)) {
            return null;
        }
        if ($date !== null && $amountText === '') {
            return null; // a dated row with no amount at all: a balance line or a description carried over
        }
        if ($date === null && $amount === null && count(StatementColumns::byNames($row)) >= 2) {
            return null; // the column names again (a statement exported page by page)
        }
        $balance = StatementValues::amount($get('balance'));

        return [
            'date' => $date['date'] ?? null, 'time' => $date['time'] ?? null,
            'amount' => $amount, 'direction' => $direction,
            'description' => StatementText::plain($get('description'), 500), 'reference' => StatementText::plain($get('reference'), 120),
            'sender' => StatementText::plain($get('sender'), 160),
            'balance' => $balance !== null ? ($balance['sign'] < 0 ? '-' : '').$balance['amount'] : null,
            'problem' => $date === null ? 'date' : ($amount === null ? 'amount' : null),
            'raw_date' => $dateCell, 'raw_amount' => $amountText,
        ];
    }

    /**
     * The amount and its direction: from a credit and a debit column, or from one signed column (with a Dr/Cr column when there is one).
     *
     * @param  callable(string): string  $get
     * @param  array<string, int>  $mapping
     * @return array{0: ?string, 1: ?string, 2: string} amount, credit|debit, the text read
     */
    private function money(callable $get, array $mapping): array
    {
        if (isset($mapping['credit']) || isset($mapping['debit'])) {
            $c = StatementValues::amount($get('credit'));
            $d = StatementValues::amount($get('debit'));
            if ($c !== null && $c['amount'] !== '0.00') {
                return [$c['amount'], $c['sign'] < 0 ? 'debit' : 'credit', $get('credit')];
            }
            if ($d !== null && $d['amount'] !== '0.00') {
                return [$d['amount'], 'debit', $get('debit')];
            }
            $text = trim($get('credit').$get('debit'));
            if (! isset($mapping['amount'])) {
                // Both empty (or zero): no amount; text that is not a number: an amount that cannot be read.
                return [null, null, $c !== null || $d !== null ? '' : $text];
            }
        }
        $raw = $get('amount');
        $a = StatementValues::amount($raw);
        if ($a === null || $a['amount'] === '0.00') {
            return [null, null, $a !== null ? '' : $raw];
        }
        $type = StatementText::fold($get('type'));
        $direction = $a['sign'] < 0 ? 'debit' : 'credit';
        if (! $a['explicit'] && $type !== '') {
            if (preg_match('/^(cr|c|credit|دائن|ايداع|له)( |$)/u', $type) === 1) {
                $direction = 'credit';
            } elseif (preg_match('/^(dr|d|debit|مدين|سحب|عليه)( |$)/u', $type) === 1) {
                $direction = 'debit';
            }
        }

        return [$a['amount'], $direction, $raw];
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, mixed>  $p
     * @return array<string, mixed>
     */
    private function lineRow(BankStatement $statement, int $lineNo, array $row, array $p, \DateTimeInterface $now): array
    {
        $bookedAt = null;
        if ($p['date'] !== null) {
            $bookedAt = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $p['date'].' '.($p['time'] ?? '00:00:00'), BusinessTime::zone())?->utc();
        }
        $status = $p['problem'] !== null ? BankStatementLine::INVALID : ($p['direction'] === 'debit' ? BankStatementLine::DEBIT : BankStatementLine::OPEN);
        $fingerprint = null;
        if ($status === BankStatementLine::OPEN) {
            $what = StatementText::compact($p['reference']);
            if ($what === '') {
                $what = StatementText::fold($p['description']);
            }
            if ($what === '') {
                $what = 'balance:'.($p['balance'] ?? '');
            }
            $fingerprint = hash('sha256', implode('|', [$p['date'], $p['amount'], $p['direction'], $what]));
        }

        return [
            'id' => (string) Str::orderedUuid(), 'bank_statement_id' => $statement->id, 'line_no' => $lineNo,
            'booked_at' => $bookedAt?->format('Y-m-d H:i:sP'), 'booked_on' => $p['date'], 'has_time' => $p['time'] !== null,
            'direction' => $p['direction'], 'amount' => $p['amount'], 'balance' => $p['balance'],
            'description' => $p['description'], 'reference' => $p['reference'], 'sender_name' => $p['sender'],
            'raw' => $status === BankStatementLine::INVALID ? json_encode(array_slice($row, 0, StatementReader::MAX_COLUMNS), JSON_UNESCAPED_UNICODE) : null,
            'fingerprint' => $fingerprint, 'status' => $status, 'problem' => $status === BankStatementLine::INVALID ? $p['problem'] : null,
            'manual' => false, 'created_at' => $now, 'updated_at' => $now,
        ];
    }

    /**
     * A credit already read, earlier in this file or in an earlier statement this person sees (same date, amount and reference), is a duplicate:
     * never matched. Whoever uploaded it, the same credit is confirmed once at most (see confirmLine and the database's unique index).
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function markDuplicates(BankStatement $statement, User $staff, array &$lines): void
    {
        $prints = array_values(array_unique(array_filter(array_column($lines, 'fingerprint'))));
        $earlier = [];
        foreach (array_chunk($prints, 1000) as $chunk) {
            BankStatementLine::whereIn('fingerprint', $chunk)->where('bank_statement_id', '!=', $statement->id)
                ->whereIn('bank_statement_id', $this->visible($staff)->select('id'))
                ->where('status', '!=', BankStatementLine::DUPLICATE)->orderBy('created_at')->get(['id', 'fingerprint'])
                ->each(function ($l) use (&$earlier) {
                    $earlier[$l->fingerprint] ??= $l->id;
                });
        }
        $seen = [];
        foreach ($lines as $i => $l) {
            $fp = $l['fingerprint'];
            if ($fp === null) {
                continue;
            }
            $original = $earlier[$fp] ?? $seen[$fp] ?? null;
            if ($original !== null) {
                $lines[$i]['status'] = BankStatementLine::DUPLICATE;
                $lines[$i]['duplicate_of'] = $original;
            } else {
                $seen[$fp] = $l['id'];
            }
        }
        foreach ($lines as $i => $l) {
            $lines[$i]['duplicate_of'] ??= null;
        }
    }

    /**
     * @param  array<string, int>  $mapping
     * @param  list<string>  $headers
     */
    private function remember(BankStatement $statement, User $staff, array $mapping, array $headers, string $dateOrder): void
    {
        $saved = [];
        foreach ($mapping as $field => $c) {
            $saved[$field] = ['index' => $c, 'label' => $headers !== [] ? StatementColumns::key($headers[$c] ?? '') : ''];
        }
        $profile = BankStatementProfile::firstOrNew(['bank_key' => $statement->bank_key]);
        $profile->forceFill(['bank_name' => $statement->bank_name, 'mapping' => $saved, 'date_order' => $dateOrder, 'updated_by' => $staff->id])->save();
    }

    /**
     * Field => column index, only the fields we know, each column used once, the date and an amount required.
     *
     * @param  array<string, int|string|null>  $mapping
     * @return array<string, int>
     */
    private function cleanMapping(array $mapping, int $width): array
    {
        $clean = [];
        foreach (StatementColumns::FIELDS as $field) {
            $v = $mapping[$field] ?? null;
            if ($v === null || $v === '' || ! is_numeric($v)) {
                continue;
            }
            $c = (int) $v;
            if ($c < 0 || $c >= max($width, 1)) {
                continue;
            }
            if (in_array($c, $clean, true)) {
                throw DomainException::make('bank_statement_mapping_twice');
            }
            $clean[$field] = $c;
        }
        if (! isset($clean['date']) || (! isset($clean['credit']) && ! isset($clean['amount']))) {
            throw DomainException::make('bank_statement_mapping');
        }

        return $clean;
    }

    /** Something a person decided on this statement: a line confirmed, set aside, or linked by hand. */
    private function decided(BankStatement $statement): bool
    {
        return BankStatementLine::where('bank_statement_id', $statement->id)
            ->where(fn ($q) => $q->whereIn('status', [BankStatementLine::CONFIRMED, BankStatementLine::NOT_CUSTOMER])->orWhere('manual', true))->exists();
    }

    private function openLine(BankStatement $statement, string $lineId): BankStatementLine
    {
        $line = Str::isUuid($lineId) ? BankStatementLine::where('bank_statement_id', $statement->id)->whereKey($lineId)->first() : null;
        if ($line === null || ! $line->isOpen() || $line->direction !== 'credit') {
            throw DomainException::make('bank_statement_line_used', 409);
        }

        return $line;
    }

    /** An order paid by Fawran that this person may decide on, by its number ("AB100024" or "100024"). */
    private function orderByNumber(User $staff, string $number): Order
    {
        $digits = preg_replace('/\D+/', '', StatementText::westernDigits($number)) ?? '';
        $order = $digits !== '' ? Order::where('number', 'AB'.$digits)->orWhere('number', strtoupper(trim($number)))->first() : null;
        $branch = $order?->fulfillments()->orderBy('number')->value('branch_id');
        if ($order === null || ! $this->scope($staff)->contains($branch)) {
            throw DomainException::make('bank_statement_order_not_found');
        }
        if ($order->payment_method !== FawranService::METHOD) {
            throw DomainException::make('bank_statement_order_not_fawran');
        }

        return $order;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return list<string>
     */
    private function column(array $rows, int $headerRow, ?int $c): array
    {
        if ($c === null) {
            return [];
        }

        return array_map(fn ($r) => (string) ($r[$c] ?? ''), array_slice($rows, $headerRow, 300));
    }

    /**
     * @param  array<string, int>  $mapping
     * @param  list<list<string>>  $rows
     * @return array<string, string>
     */
    private function describeMapping(array $mapping, array $rows, int $headerRow): array
    {
        $headers = $headerRow > 0 ? ($rows[$headerRow - 1] ?? []) : [];

        return array_map(fn ($c) => $this->letter($c).(($headers[$c] ?? '') !== '' ? ' ('.Str::limit((string) $headers[$c], 40).')' : ''), $mapping);
    }

    public function letter(int $c): string
    {
        $s = '';
        $c++;
        while ($c > 0) {
            $m = ($c - 1) % 26;
            $s = chr(65 + $m).$s;
            $c = intdiv($c - $m - 1, 26);
        }

        return $s;
    }

    private function bankKey(string $bank): string
    {
        $key = str_replace(' ', '-', StatementText::fold($bank));

        return mb_substr($key !== '' ? $key : 'bank', 0, 60);
    }

    /** The private disk: like the transfer receipts, never the public one. */
    private function disk(): string
    {
        $disk = (string) config('platform.media.disk');

        return $disk === 'public' ? 'local' : $disk;
    }

    private function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value) ? "'".$value : $value;
    }
}
