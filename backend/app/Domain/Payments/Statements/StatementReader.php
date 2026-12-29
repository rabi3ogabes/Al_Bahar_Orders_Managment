<?php

namespace App\Domain\Payments\Statements;

use App\Support\DomainException;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

/**
 * Reads a bank statement file into rows of text cells (docs/api/FAWRAN.md, "Bank statement matching"). Nothing in it is ever run or evaluated:
 *
 *  - CSV (the main way): any of , ; tab | between the cells, UTF-8 (with or without its BOM), UTF-16 (Excel's "Unicode text") or Windows-1256
 *    (Arabic Windows), Arabic digits as they come.
 *  - XLSX: the FIRST sheet only, every cell as text; a formula gives the value Excel saved with it, never a computed one. The file is checked before
 *    it is opened (a real Excel workbook, at most 5 MB, at most 64 MB once unpacked) so a crafted file cannot exhaust the memory.
 *  - Refused: the old .xls, OpenDocument (.ods) and anything else ("save it as CSV").
 *
 * At most 5,000 rows: a longer statement is refused with a clear message (download a shorter period), never cut silently.
 */
final class StatementReader
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_ROWS = 5000;

    public const MAX_COLUMNS = 40;

    private const MAX_CELL = 500;

    /** What an XLSX may unpack to, at most (a 5 MB workbook is usually 20 to 40 MB of XML). */
    private const MAX_UNPACKED = 64 * 1024 * 1024;

    /**
     * $limit: read only the first rows (choosing the columns needs no more), never refusing a long file then.
     *
     * @return array{format: string, encoding: ?string, delimiter: ?string, rows: list<list<string>>}
     *
     * @throws DomainException bank_statement_too_large | bank_statement_xls | bank_statement_ods | bank_statement_unreadable | bank_statement_too_many_rows | bank_statement_empty
     */
    public function read(string $path, string $originalName = '', ?int $limit = null): array
    {
        $size = @filesize($path);
        if ($size === false || $size === 0) {
            throw DomainException::make('bank_statement_empty');
        }
        if ($size > self::MAX_BYTES) {
            throw DomainException::make('bank_statement_too_large', 422, ['max' => '5 MB']);
        }
        $head = (string) file_get_contents($path, false, null, 0, 8);
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw DomainException::make('bank_statement_xls');
        }
        if ($ext === 'ods' || $ext === 'xls') {
            throw DomainException::make($ext === 'ods' ? 'bank_statement_ods' : 'bank_statement_xls');
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            $rows = $this->xlsx($path, $limit);
            $result = ['format' => 'xlsx', 'encoding' => null, 'delimiter' => null, 'rows' => $rows];
        } else {
            $result = $this->csv((string) file_get_contents($path), $limit);
        }
        $rows = $this->trimRows($result['rows']);
        if ($rows === []) {
            throw DomainException::make('bank_statement_empty');
        }
        $result['rows'] = $rows;

        return $result;
    }

    /** @return array{format: string, encoding: string, delimiter: string, rows: list<list<string>>} */
    public function csv(string $bytes, ?int $limit = null): array
    {
        [$text, $encoding] = $this->decode($bytes);
        if (preg_match('/[\x00-\x08\x0E-\x1F]/', substr($text, 0, 4096)) === 1) {
            // Binary content that is not text in any encoding we know (a PDF, an image, a zip renamed to .csv).
            throw DomainException::make('bank_statement_unreadable');
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $delimiter = $this->delimiter($text);
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw DomainException::make('bank_statement_unreadable');
        }
        fwrite($stream, $text);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($limit !== null && count($rows) >= $limit) {
                break;
            }
            if (count($rows) >= self::MAX_ROWS + StatementColumns::HEADER_SCAN) {
                fclose($stream);
                throw DomainException::make('bank_statement_too_many_rows', 422, ['max' => number_format(self::MAX_ROWS)]);
            }
            $rows[] = array_map(fn ($c) => $this->cell($c), array_slice($row, 0, self::MAX_COLUMNS));
        }
        fclose($stream);

        return ['format' => 'csv', 'encoding' => $encoding, 'delimiter' => $delimiter, 'rows' => $rows];
    }

    /**
     * The text as UTF-8 and the encoding it came in.
     *
     * @return array{0: string, 1: string}
     */
    private function decode(string $bytes): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return [substr($bytes, 3), 'UTF-8'];
        }
        $le = str_starts_with($bytes, "\xFF\xFE");
        $be = str_starts_with($bytes, "\xFE\xFF");
        if (! $le && ! $be && strlen($bytes) >= 4) {
            // UTF-16 without its mark: every other byte of plain text is a zero.
            $probe = substr($bytes, 0, 2000);
            $even = $odd = 0;
            for ($i = 0, $n = strlen($probe) - 1; $i < $n; $i += 2) {
                $even += $probe[$i] === "\0" ? 1 : 0;
                $odd += $probe[$i + 1] === "\0" ? 1 : 0;
            }
            $half = strlen($probe) / 2;
            $le = $odd > $half * 0.3 && $even < $half * 0.05;
            $be = ! $le && $even > $half * 0.3 && $odd < $half * 0.05;
        }
        if ($le || $be) {
            $enc = $le ? 'UTF-16LE' : 'UTF-16BE';
            $text = mb_convert_encoding($bytes, 'UTF-8', $enc);
            $text = preg_replace('/^\x{FEFF}/u', '', $text) ?? $text;

            return [$text, $enc];
        }
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return [$bytes, 'UTF-8'];
        }
        $text = @iconv('CP1256', 'UTF-8//IGNORE', $bytes);
        if ($text === false) {
            throw DomainException::make('bank_statement_unreadable');
        }

        return [$text, 'Windows-1256'];
    }

    /** The character between the cells: the one that splits the first lines into the same number of cells, most often and most cells. */
    private function delimiter(string $text): string
    {
        $lines = array_slice(array_values(array_filter(explode("\n", substr($text, 0, 65536)), fn ($l) => trim($l) !== '')), 0, 40);
        $best = ',';
        $bestScore = -1.0;
        foreach ([',', ';', "\t", '|'] as $d) {
            $counts = array_map(fn ($l) => count(str_getcsv($l, $d, '"', '')), $lines);
            $counts = array_values(array_filter($counts, fn ($c) => $c > 1));
            if ($counts === []) {
                continue;
            }
            $freq = array_count_values($counts);
            arsort($freq);
            $mode = (int) array_key_first($freq);
            $score = $freq[$mode] * 10 + $mode;
            if ($score > $bestScore) {
                $best = $d;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /** @return list<list<string>> */
    private function xlsx(string $path, ?int $limit): array
    {
        $this->assertWorkbook($path);
        $options = new Options;
        $options->SHOULD_FORMAT_DATES = false;
        // Keep the empty rows, so a line's number is the row Excel shows.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    if ($limit !== null && count($rows) >= $limit) {
                        break;
                    }
                    if (count($rows) >= self::MAX_ROWS + StatementColumns::HEADER_SCAN) {
                        throw DomainException::make('bank_statement_too_many_rows', 422, ['max' => number_format(self::MAX_ROWS)]);
                    }
                    $cells = [];
                    foreach (array_slice($row->getCells(), 0, self::MAX_COLUMNS) as $cell) {
                        $cells[] = $this->cell($this->text($cell));
                    }
                    $rows[] = $cells;
                }
                break; // the first sheet only
            }
        } catch (DomainException $e) {
            throw $e;
        } catch (Throwable) {
            throw DomainException::make('bank_statement_unreadable');
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /** A real Excel workbook, small once unpacked; an OpenDocument sheet is told apart (it is a zip too). */
    private function assertWorkbook(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw DomainException::make('bank_statement_unreadable');
        }
        try {
            if ($zip->locateName('mimetype') !== false && str_contains((string) $zip->getFromName('mimetype', 128), 'opendocument')) {
                throw DomainException::make('bank_statement_ods');
            }
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('xl/workbook.xml') === false) {
                throw DomainException::make('bank_statement_unreadable');
            }
            if ($zip->numFiles > 2000) {
                throw DomainException::make('bank_statement_unreadable');
            }
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $total += $stat === false ? 0 : (int) $stat['size'];
                if ($total > self::MAX_UNPACKED) {
                    throw DomainException::make('bank_statement_too_large', 422, ['max' => '5 MB']);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** A spreadsheet cell as text. A formula is never computed: the value Excel saved with it, or its text when there is none. */
    private function text(Cell $cell): string
    {
        $value = $cell instanceof Cell\FormulaCell ? $cell->getComputedValue() : $cell->getValue();
        if ($cell instanceof Cell\FormulaCell && ($value === null || $value === '')) {
            $value = $cell->getValue();
        }

        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('H:i:s') === '00:00:00' ? $value->format('Y-m-d') : $value->format('Y-m-d H:i:s'),
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_int($value) => (string) $value,
            is_float($value) => $this->number($value),
            is_string($value) => $value,
            default => '',
        };
    }

    /** 1250.5 → "1250.5", without the exponent PHP would write for large or tiny numbers. */
    private function number(float $v): string
    {
        if (! is_finite($v)) {
            return '';
        }
        $s = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');

        return $s === '-0' ? '0' : $s;
    }

    /** Plain text: no control characters, one line, trimmed, at most 500 characters. */
    private function cell(?string $value): string
    {
        $value = (string) $value;
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }
        $value = preg_replace('/[\x00-\x1F\x7F\x{FEFF}]+/u', ' ', $value) ?? '';

        return mb_substr(trim($value), 0, self::MAX_CELL);
    }

    /**
     * Rows without their trailing empty cells, and without the empty rows at the end (the ones in the middle are kept, so the row numbers stay).
     *
     * @param  list<list<string>>  $rows
     * @return list<list<string>>
     */
    private function trimRows(array $rows): array
    {
        foreach ($rows as $i => $row) {
            while ($row !== [] && end($row) === '') {
                array_pop($row);
            }
            $rows[$i] = $row;
        }
        while ($rows !== [] && end($rows) === []) {
            array_pop($rows);
        }

        return array_values($rows);
    }
}
