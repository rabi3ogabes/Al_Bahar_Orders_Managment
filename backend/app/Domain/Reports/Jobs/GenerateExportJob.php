<?php

namespace App\Domain\Reports\Jobs;

use App\Domain\Identity\Models\User;
use App\Domain\Reports\Models\DataExport;
use App\Domain\Reports\Services\ReportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Builds a report export as UTF-8 CSV (with BOM for Excel Arabic support) on the private disk. Links expire after 24h. */
class GenerateExportJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 2;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue('exports');
    }

    public function handle(ReportService $reports): void
    {
        $export = DataExport::findOrFail($this->exportId);
        $export->update(['status' => 'processing']);
        try {
            $f = $export->filters;
            $result = $reports->run(User::findOrFail($export->user_id), $export->type, $f['from'], $f['to'], $f['branch_id'] ?? null, (bool) ($f['assembly_only'] ?? false));
            $path = 'exports/'.$export->id.'.csv';
            $h = fopen('php://temp', 'w+');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, $result['columns']);
            foreach ($result['rows'] as $row) {
                fputcsv($h, array_map(fn ($v) => self::cell($v), array_values($row)));
            }
            rewind($h);
            Storage::disk('local')->put($path, stream_get_contents($h));
            fclose($h);
            $export->update(['status' => 'completed', 'disk' => 'local', 'path' => $path, 'row_count' => count($result['rows']), 'completed_at' => now(), 'expires_at' => now()->addDay()]);
        } catch (Throwable $e) {
            $export->update(['status' => 'failed', 'error' => substr($e->getMessage(), 0, 490)]);
            throw $e;
        }
    }

    /**
     * One CSV cell, safe to open in a spreadsheet: text that starts like a formula (= + - @, or a tab / carriage return) is kept as text with a
     * leading apostrophe. A negative amount stays a number: "-120.00" (a refund, a negative net figure) is a value, not a formula, and must not
     * turn into the text "'-120.00" that no spreadsheet adds up. A phone number such as "+97455123456" keeps its apostrophe, so its + stays.
     */
    public static function cell(mixed $v): mixed
    {
        if (is_array($v)) {
            return json_encode($v);
        }
        if (! is_string($v) || preg_match('/^-\d+(\.\d+)?$/', $v)) {
            return $v;
        }

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }
}
