<?php

namespace App\Jobs\Exports;

use App\Exports\ClubsExport;
use App\Models\DataExport;
use App\Services\Export\DataExportManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use RuntimeException;
use Throwable;

/**
 * Writes every club to a private file and tells the person who asked for it.
 */
class ExportClubsJob implements ShouldQueue
{
    use Queueable;

    /** Below the queue's 90 second retry_after, so a job never runs twice at once. */
    public int $timeout = 80;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $exportId) {}

    public function handle(DataExportManager $manager): void
    {
        $export = DataExport::query()->find($this->exportId);

        if ($export === null || ! $manager->begin($export)) {
            return;
        }

        $csv = $export->format === DataExport::FORMAT_CSV;
        $clubs = new ClubsExport($csv);
        $rowCount = $clubs->query()->count();
        $path = $manager->newPath($export);

        try {
            $stored = Excel::store($clubs, $path, 'local', $csv ? ExcelType::CSV : ExcelType::XLSX);
        } finally {
            // The binder is global; the export must not leave it behind in a queue worker.
            Cell::setValueBinder(new DefaultValueBinder);
        }

        throw_unless($stored, RuntimeException::class, 'The export file could not be stored.');

        $manager->complete($export, $path, $rowCount);
    }

    public function failed(?Throwable $exception): void
    {
        $export = DataExport::query()->find($this->exportId);

        if ($export !== null) {
            app(DataExportManager::class)->fail($export);
        }
    }
}
