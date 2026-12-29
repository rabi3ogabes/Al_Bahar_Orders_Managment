<?php

use App\Domain\Identity\Models\User;
use App\Domain\Payments\Models\BankStatement;
use App\Domain\Payments\Services\BankStatementService;
use App\Support\BusinessTime;
use Illuminate\Http\UploadedFile;

// Fixtures for the bank statement matching tests (docs/api/FAWRAN.md, "Bank statement matching"): statements are built here, in the test, the way
// banks write them. require_once keeps them defined once per run.

/** Rows as CSV text (quoted where needed), with the given separator. */
function statementCsv(array $rows, string $delimiter = ','): string
{
    $out = fopen('php://temp', 'w+');
    foreach ($rows as $row) {
        fputcsv($out, $row, $delimiter, '"', '');
    }
    rewind($out);
    $csv = (string) stream_get_contents($out);
    fclose($out);

    return $csv;
}

/** Today in Qatar, as a statement writes it ("d/m/Y" by default). */
function statementDay(int $daysAgo = 0, string $format = 'd/m/Y'): string
{
    return BusinessTime::now()->subDays($daysAgo)->format($format);
}

function statementUpload(User $staff, string $content, string $name = 'statement.csv', string $bank = 'Doha Bank'): BankStatement
{
    return app(BankStatementService::class)->upload($staff, UploadedFile::fake()->createWithContent($name, $content), $bank);
}

/** Uploads and matches with the columns found (or those given): the statement with its lines read and its suggestions made. */
function statementMatched(User $staff, string $content, string $name = 'statement.csv', ?array $mapping = null, bool $remember = false): BankStatement
{
    $s = statementUpload($staff, $content, $name);

    return app(BankStatementService::class)->apply($s, $staff, $mapping ?? $s->mapping, $s->header_row, $s->date_order, $remember);
}

/** A typical English export: the account details on top, then Date, Description, Reference, Debit, Credit, Balance. */
function statementEnglish(array $lines): string
{
    $rows = [['Doha Bank - Account Statement'], ['Account', implode('', ['QA', '58', 'DOHB', str_repeat('0', 9), '12345678', 'ABCD'])], ['Period', statementDay(7), statementDay()], [],
        ['Transaction Date', 'Value Date', 'Description', 'Reference', 'Debit', 'Credit', 'Balance']];
    $balance = 50000;
    foreach ($lines as $l) {
        $balance += (float) str_replace(',', '', $l['credit'] ?? '0') - (float) str_replace(',', '', $l['debit'] ?? '0');
        $rows[] = [$l['date'] ?? statementDay(), $l['date'] ?? statementDay(), $l['description'] ?? '', $l['reference'] ?? '', $l['debit'] ?? '', $l['credit'] ?? '',
            number_format($balance, 2)];
    }
    $rows[] = ['', '', 'Closing balance', '', '', '', number_format($balance, 2)];

    return statementCsv($rows);
}

/**
 * A small Excel workbook written by hand, the way Excel saves one: text as inline strings, numbers as numbers, a formula with the value Excel
 * computed and saved beside it (['f' => 'SUM(1,2)', 'v' => '3'], or 't' => 'str' for text). A second sheet that must never be read.
 */
function statementXlsx(array $rows, array $secondSheet = [['Never read', '999.00']]): string
{
    $sheet = function (array $rows): string {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach ($rows as $r => $row) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $cell) {
                $ref = chr(65 + $c).($r + 1);
                if (is_array($cell)) {
                    $type = ($cell['t'] ?? 'n') === 'str' ? ' t="str"' : '';
                    $xml .= '<c r="'.$ref.'"'.$type.'><f>'.htmlspecialchars($cell['f'], ENT_XML1).'</f>'.(isset($cell['v']) ? '<v>'.htmlspecialchars($cell['v'], ENT_XML1).'</v>' : '').'</c>';
                } elseif (is_int($cell) || is_float($cell)) {
                    $xml .= '<c r="'.$ref.'"><v>'.$cell.'</v></c>';
                } elseif ($cell !== '' && $cell !== null) {
                    $xml .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.htmlspecialchars((string) $cell, ENT_XML1).'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    };
    $path = tempnam(sys_get_temp_dir(), 'xl');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        .'<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
    $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        .'<sheets><sheet name="Statement" sheetId="1" r:id="rId1"/><sheet name="Notes" sheetId="2" r:id="rId2"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet($rows));
    $zip->addFromString('xl/worksheets/sheet2.xml', $sheet($secondSheet));
    $zip->close();
    $bytes = (string) file_get_contents($path);
    @unlink($path);

    return $bytes;
}
