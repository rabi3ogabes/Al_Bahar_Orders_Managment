<?php

use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Models\BankStatementLine;
use App\Domain\Payments\Models\BankStatementProfile;
use App\Domain\Payments\Services\BankStatementService;
use App\Domain\Payments\Statements\StatementColumns;
use App\Domain\Payments\Statements\StatementReader;
use App\Domain\Payments\Statements\StatementValues;
use App\Support\DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/FawranSupport.php';
require_once __DIR__.'/BankStatementSupport.php';

/*
 * Reading the bank statement (docs/api/FAWRAN.md, "Bank statement matching"): CSV in any separator and encoding banks use, Excel workbooks read as
 * text (formulas never run), the columns found from English and Arabic names, Arabic digits, one signed amount column or a credit and a debit column,
 * duplicates flagged, and the limits.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->finance = staffWithRole('accountant');
    $this->svc = app(BankStatementService::class);
});

it('reads an English export with the account details on top, a credit and a debit column, and keeps the file private', function () {
    $s = statementUpload($this->finance, statementEnglish([
        ['description' => 'FAWRAN TRF FROM NOOR KUWARI AB100123', 'reference' => 'FT26001', 'credit' => '1,015.00'],
        ['description' => 'POS PURCHASE CARREFOUR', 'reference' => 'POS991', 'debit' => '245.50'],
        ['description' => 'IPP INWARD SARA AHMED', 'reference' => 'FT26002', 'credit' => '2,030.00'],
    ]), 'Doha Bank Statement.csv');

    expect($s->status)->toBe(BankStatement::MAPPING)->and($s->format)->toBe('csv')->and($s->encoding)->toBe('UTF-8')->and($s->delimiter)->toBe(',')
        ->and($s->header_row)->toBe(5)->and($s->bank_name)->toBe('Doha Bank')->and($s->date_order)->toBe('dmy')
        ->and($s->mapping)->toBe(['balance' => 6, 'credit' => 5, 'date' => 0, 'debit' => 4, 'description' => 2, 'reference' => 3])
        ->and($s->file_disk)->toBe('local')->and($s->file_path)->toStartWith('bank-statements/'.$s->id.'/')
        ->and(json_encode($s->toArray()))->not->toContain('bank-statements/');
    Storage::disk('local')->assertExists($s->file_path);

    $preview = $this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order);
    expect($preview)->toHaveCount(3)
        ->and($preview[0])->toMatchArray(['row' => 6, 'date' => statementDay(0, 'Y-m-d'), 'amount' => '1015.00', 'direction' => 'credit', 'reference' => 'FT26001', 'problem' => null])
        ->and($preview[1])->toMatchArray(['amount' => '245.50', 'direction' => 'debit']);

    $s = $this->svc->apply($s, $this->finance, $s->mapping, $s->header_row, $s->date_order, false);
    expect($s->status)->toBe(BankStatement::MATCHED)->and($s->lines_count)->toBe(3)->and($s->credits_count)->toBe(2)
        ->and($s->unmatched_count)->toBe(2)->and($s->invalid_count)->toBe(0)
        ->and(BankStatementLine::where('bank_statement_id', $s->id)->orderBy('line_no')->pluck('status')->all())->toBe(['open', 'debit', 'open'])
        ->and(BankStatementLine::where('line_no', 6)->value('balance'))->toBe('51015.00');
});

it('reads Arabic column names, Arabic digits and the Arabic decimal and thousands signs, with a semicolon between the cells', function () {
    $s = statementUpload($this->finance, statementCsv([
        ['كشف حساب - بنك الدوحة'],
        ['التاريخ', 'البيان', 'رقم المرجع', 'مدين', 'دائن', 'الرصيد', 'اسم المرسل'],
        ['٢٨/١٢/٢٠٢٦', 'تحويل فوران وارد', 'FT٧٧١٢٣', '', '١٬٠١٥٫٠٠', '٥١٬٠١٥٫٠٠', 'نور الكواري'],
        ['٢٨/١٢/٢٠٢٦', 'سحب نقدي', '٩٩١', '٢٠٠٫٠٠', '', '٥٠٬٨١٥٫٠٠', ''],
    ], ';'), 'كشف.csv', 'بنك الدوحة');

    expect($s->encoding)->toBe('UTF-8')->and($s->delimiter)->toBe(';')->and($s->header_row)->toBe(2)->and($s->bank_key)->toBe('بنك-الدوحه')
        ->and($s->mapping)->toBe(['balance' => 5, 'credit' => 4, 'date' => 0, 'debit' => 3, 'description' => 1, 'reference' => 2, 'sender' => 6]);
    $p = $this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order);
    expect($p[0])->toMatchArray(['date' => '2026-12-28', 'amount' => '1015.00', 'direction' => 'credit', 'reference' => 'FT٧٧١٢٣', 'sender' => 'نور الكواري', 'balance' => '51015.00'])
        ->and($p[1])->toMatchArray(['amount' => '200.00', 'direction' => 'debit']);
});

it('reads a file saved in the Windows Arabic encoding', function () {
    $csv = statementCsv([['تاريخ العملية', 'تفاصيل العملية', 'المرجع', 'المبلغ'], ['28/12/2026', 'حوالة واردة من سارة أحمد', 'FT1', '1,015.00'], ['28/12/2026', 'رسوم', 'C1', '-15.00']]);
    $s = statementUpload($this->finance, (string) iconv('UTF-8', 'CP1256', $csv), 'windows.csv');
    expect($s->encoding)->toBe('Windows-1256')->and($s->mapping)->toMatchArray(['date' => 0, 'description' => 1, 'reference' => 2, 'amount' => 3]);
    $p = $this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order);
    expect($p[0])->toMatchArray(['description' => 'حوالة واردة من سارة أحمد', 'amount' => '1015.00', 'direction' => 'credit'])
        ->and($p[1])->toMatchArray(['amount' => '15.00', 'direction' => 'debit']);
});

it('reads Excel\'s Unicode text (UTF-16 with tabs) and a UTF-8 file with its mark', function () {
    $rows = [['Date', 'Narrative', 'Amount', 'Balance'], ['2026-12-28 14:05', 'TRF FROM SARA AB100200', '-1,250.00', '10,000.00'], ['2026-12-28 15:10', 'FAWRAN IN', '300.00', '10,300.00']];
    $utf16 = "\xFF\xFE".mb_convert_encoding(statementCsv($rows, "\t"), 'UTF-16LE', 'UTF-8');
    $s = statementUpload($this->finance, $utf16, 'export.txt');
    expect($s->encoding)->toBe('UTF-16LE')->and($s->delimiter)->toBe('tab')->and($s->mapping)->toMatchArray(['date' => 0, 'description' => 1, 'amount' => 2, 'balance' => 3]);
    $p = $this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order);
    expect($p[0])->toMatchArray(['amount' => '1250.00', 'direction' => 'debit', 'time' => '14:05:00'])->and($p[1])->toMatchArray(['amount' => '300.00', 'direction' => 'credit']);

    $bom = statementUpload($this->finance, "\xEF\xBB\xBF".statementCsv($rows), 'bom.csv');
    expect($bom->encoding)->toBe('UTF-8')->and($bom->mapping['date'])->toBe(0);
});

it('reads one signed amount column with a Dr/Cr column, CR and DR written beside the amount, and dates with month names', function () {
    $s = statementUpload($this->finance, statementCsv([
        ['Posting Date', 'Details', 'Ref No', 'Amount (QAR)', 'Dr/Cr'],
        ['28-Dec-2026', 'INWARD FAWRAN', 'IPP1', '1,015.00', 'CR'],
        ['28 Dec 2026', 'CHARGES', 'CHG1', '15.00', 'DR'],
        ['Dec 28, 2026', 'INWARD FAWRAN', 'IPP2', '500.00 CR', ''],
        ['27/12/2026', 'REVERSAL', 'R1', '(75.00)', ''],
    ]));
    expect($s->mapping)->toMatchArray(['date' => 0, 'description' => 1, 'reference' => 2, 'amount' => 3, 'type' => 4]);
    $p = collect($this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order));
    expect($p->pluck('direction')->all())->toBe(['credit', 'debit', 'credit', 'debit'])
        ->and($p->pluck('date')->all())->toBe(['2026-12-28', '2026-12-28', '2026-12-28', '2026-12-27'])
        ->and($p->pluck('amount')->all())->toBe(['1015.00', '15.00', '500.00', '75.00']);
});

it('reads month-first dates when the file can only be month-first, and lets the person say so', function () {
    $s = statementUpload($this->finance, statementCsv([['Date', 'Description', 'Credit'], ['12/28/2026', 'A', '10.00'], ['01/02/2026', 'B', '20.00']]));
    expect($s->date_order)->toBe('mdy');
    $p = $this->svc->preview($s, $s->mapping, 1, 'mdy');
    expect($p[1]['date'])->toBe('2026-01-02')->and($this->svc->preview($s, $s->mapping, 1, 'dmy')[1]['date'])->toBe('2026-02-01');
});

it('reads the first sheet of a workbook as text, keeps the value Excel saved for a formula and never runs one', function () {
    $xlsx = statementXlsx([
        ['Transaction Date', 'Description', 'Reference', 'Credit', 'Debit'],
        [46384.4375, ['f' => 'HYPERLINK("http://example.test","pay")', 'v' => 'FAWRAN FROM NOOR', 't' => 'str'], 'FT1', ['f' => '1000+15.5', 'v' => '1015.5'], ''],
        ['2026-12-28', ['f' => 'CONCAT("A","B")', 't' => 'str'], 'ATM1', '', 200],
    ]);
    $s = statementUpload($this->finance, $xlsx, 'statement.xlsx');
    expect($s->format)->toBe('xlsx')->and($s->encoding)->toBeNull()->and($s->mapping)->toMatchArray(['date' => 0, 'description' => 1, 'reference' => 2, 'credit' => 3, 'debit' => 4]);
    $p = $this->svc->preview($s, $s->mapping, $s->header_row, $s->date_order);
    expect($p)->toHaveCount(2)
        // The value Excel saved, never the formula computed again; a formula without a saved value stays its text.
        ->and($p[0])->toMatchArray(['date' => '2026-12-28', 'time' => '10:30:00', 'amount' => '1015.50', 'direction' => 'credit', 'description' => 'FAWRAN FROM NOOR'])
        ->and($p[1])->toMatchArray(['amount' => '200.00', 'direction' => 'debit', 'description' => '=CONCAT("A","B")']);

    // The result file never hands a formula to a spreadsheet: the text is quoted.
    $s = $this->svc->apply($s, $this->finance, $s->mapping, $s->header_row, $s->date_order, false);
    expect($s->lines_count)->toBe(2)->and($this->svc->exportRows($s, $this->finance)[2][4])->toBe("'=CONCAT(\"A\",\"B\")");
});

it('marks a line read twice, in the same file or in an earlier statement, as a duplicate that is never matched', function () {
    $lines = [
        ['description' => 'FAWRAN FROM NOOR', 'reference' => 'FT500', 'credit' => '1,015.00'],
        ['description' => 'FAWRAN FROM NOOR', 'reference' => 'FT500', 'credit' => '1,015.00'],
        ['description' => 'FAWRAN FROM SARA', 'reference' => 'FT501', 'credit' => '1,015.00'],
    ];
    $first = statementMatched($this->finance, statementEnglish($lines));
    $rows = BankStatementLine::where('bank_statement_id', $first->id)->orderBy('line_no')->get();
    expect($rows->pluck('status')->all())->toBe(['open', 'duplicate', 'open'])->and($rows[1]->duplicate_of)->toBe($rows[0]->id)
        ->and($first->duplicates_count)->toBe(1);

    // The same lines in the next statement (the periods overlap), plus a new one.
    $second = statementMatched($this->finance, statementEnglish([...$lines, ['description' => 'FAWRAN FROM HUDA', 'reference' => 'FT502', 'credit' => '99.00']]));
    $rows = BankStatementLine::where('bank_statement_id', $second->id)->orderBy('line_no')->get();
    expect($rows->pluck('status')->all())->toBe(['duplicate', 'duplicate', 'duplicate', 'open'])
        ->and($rows[0]->duplicate_of)->toBe(BankStatementLine::where('bank_statement_id', $first->id)->where('line_no', 6)->value('id'))
        ->and($second->duplicates_count)->toBe(3)->and($second->credits_count)->toBe(4);
});

it('flags a line whose date or amount cannot be read, and skips titles, balances and totals', function () {
    $s = statementMatched($this->finance, statementCsv([
        ['Date', 'Description', 'Credit', 'Debit', 'Balance'],
        ['', 'Opening balance', '', '', '1,000.00'],
        [statementDay(), 'GOOD', '50.00', '', '1,050.00'],
        ['yesterday', 'BAD DATE', '60.00', '', ''],
        [statementDay(), 'BAD AMOUNT', 'sixty', '', ''],
        [statementDay(), 'Balance only', '', '', '1,050.00'],
        ['', 'Total', '110.00', '0.00', ''],
    ]));
    $rows = BankStatementLine::where('bank_statement_id', $s->id)->orderBy('line_no')->get();
    expect($rows->pluck('line_no')->all())->toBe([3, 4, 5])->and($rows->pluck('status')->all())->toBe(['open', 'invalid', 'invalid'])
        ->and($rows->pluck('problem')->all())->toBe([null, 'date', 'amount'])->and($rows[1]->raw)->toContain('yesterday')
        ->and($s->invalid_count)->toBe(2);
});

it('remembers the columns for the bank and finds them on the next statement even when they moved', function () {
    $s = statementUpload($this->finance, statementCsv([['Booked', 'Text', 'Ref', 'In', 'Out'], [statementDay(), 'X', 'R1', '10.00', '']]), 'a.csv', 'Commercial Bank');
    // Unusual names: the person picks the columns once and asks to remember them.
    $mapping = ['date' => 0, 'description' => 1, 'reference' => 2, 'credit' => 3, 'debit' => 4];
    $this->svc->apply($s, $this->finance, $mapping, 1, 'dmy', true);
    $profile = BankStatementProfile::where('bank_key', 'commercial-bank')->sole();
    expect($profile->mapping['credit'])->toBe(['index' => 3, 'label' => 'in'])->and($profile->bank_name)->toBe('Commercial Bank');

    $next = statementUpload($this->finance, statementCsv([['Ref', 'Booked', 'Out', 'In', 'Text'], ['R2', statementDay(), '', '20.00', 'Y']]), 'b.csv', 'commercial bank');
    expect($next->mapping)->toMatchArray(['reference' => 0, 'date' => 1, 'debit' => 2, 'credit' => 3, 'description' => 4])
        ->and($this->svc->knownBanks())->toBe(['Commercial Bank']);
});

it('refuses what it cannot read safely, with a message that says what to do', function (string $name, string $content, string $code) {
    try {
        statementUpload($this->finance, $content, $name);
        $this->fail('should be refused');
    } catch (DomainException $e) {
        expect($e->errorCode)->toBe($code)->and($e->getMessage())->not->toContain('errors.');
    }
    expect(BankStatement::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'old Excel' => ['statement.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 100), 'bank_statement_xls'],
    'OpenDocument' => ['statement.ods', "PK\x03\x04".str_repeat('x', 100), 'bank_statement_ods'],
    'a picture' => ['statement.png', "\x89PNG\r\n", 'bank_statement_type'],
    'empty' => ['statement.csv', '', 'bank_statement_empty'],
    'binary' => ['statement.csv', "\x00\x01\x02\x03binary\x00\x00\x05", 'bank_statement_unreadable'],
    'a zip that is not a workbook' => ['statement.xlsx', "PK\x03\x04".str_repeat('y', 200), 'bank_statement_unreadable'],
]);

it('refuses a file over 5 MB and a statement of more than 5,000 lines', function () {
    $big = UploadedFile::fake()->create('big.csv', 5 * 1024 + 1, 'text/csv');
    expect(fn () => $this->svc->upload($this->finance, $big, 'Doha Bank'))->toThrow(DomainException::class, __('errors.bank_statement_too_large', ['max' => '5 MB']));

    $rows = [['Date', 'Description', 'Credit']];
    for ($i = 0; $i < StatementReader::MAX_ROWS + StatementColumns::HEADER_SCAN + 1; $i++) {
        $rows[] = ['28/12/2026', 'L'.$i, '1.00'];
    }
    expect(fn () => statementUpload($this->finance, statementCsv($rows)))->toThrow(DomainException::class, __('errors.bank_statement_too_many_rows', ['max' => '5,000']));
});

it('reads the amounts and dates banks write', function (string $cell, ?string $amount, int $sign) {
    $a = StatementValues::amount($cell);
    expect($a['amount'] ?? null)->toBe($amount);
    if ($amount !== null) {
        expect($a['sign'])->toBe($sign);
    }
})->with([
    ['1,250.50', '1250.50', 1], ['1.250,50', '1250.50', 1], ['QAR 1,250.50', '1250.50', 1], ['1,250.50 CR', '1250.50', 1], ['1,250.50 DR', '1250.50', -1],
    ['(150.00)', '150.00', -1], ['-150', '150.00', -1], ['150-', '150.00', -1], ['٢٬٥٠٠٫٧٥', '2500.75', 1], ['١٥٠', '150.00', 1], ['abc', null, 1],
    ['1234,5', '1234.50', 1], ['12,345,678.90', '12345678.90', 1],
]);

it('refuses a column used for two fields and a mapping without the date or an amount', function () {
    $s = statementUpload($this->finance, statementEnglish([['description' => 'X', 'credit' => '10.00']]));
    expect(fn () => $this->svc->apply($s, $this->finance, ['date' => 0, 'credit' => 0], 5, 'dmy', false))->toThrow(DomainException::class, __('errors.bank_statement_mapping_twice'))
        ->and(fn () => $this->svc->apply($s, $this->finance, ['description' => 2], 5, 'dmy', false))->toThrow(DomainException::class, __('errors.bank_statement_mapping'));
});
