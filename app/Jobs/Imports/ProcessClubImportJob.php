<?php

namespace App\Jobs\Imports;

use App\Enums\DataImportFailure;
use App\Enums\DataImportRowResult;
use App\Enums\DataImportStatus;
use App\Models\DataImport;
use App\Services\Import\Clubs\ClubImporter;
use App\Services\Import\DataImportManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Writes the next batch of a confirmed club import, then queues itself again.
 * Rows and progress are saved together, so a job that dies is simply retried and
 * continues with the rows that are still pending.
 */
class ProcessClubImportJob implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 100;

    /** Below the queue's 90 second retry_after, so a job never runs twice at once. */
    public int $timeout = 80;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $importId) {}

    public function handle(ClubImporter $importer, DataImportManager $manager): void
    {
        $import = DataImport::query()->find($this->importId);

        if ($import === null) {
            return;
        }

        $hasMore = false;

        $manager->transition(
            $import,
            [DataImportStatus::Queued, DataImportStatus::Processing],
            function (DataImport $locked) use ($importer, $manager, &$hasMore): void {
                $rows = $locked->rows()
                    ->where('result', DataImportRowResult::Pending)
                    ->orderBy('line_number')
                    ->limit(self::CHUNK)
                    ->get();

                if ($rows->isNotEmpty()) {
                    $matcher = $importer->matcher();

                    foreach ($rows as $row) {
                        $importer->apply($row, $matcher);
                    }
                }

                $results = $rows->countBy(fn ($row): string => $row->result->value);

                $locked->fill([
                    'status' => DataImportStatus::Processing,
                    'processed_rows' => $locked->processed_rows + $rows->count(),
                    'created_count' => $locked->created_count + $results->get(DataImportRowResult::Created->value, 0),
                    'updated_count' => $locked->updated_count + $results->get(DataImportRowResult::Updated->value, 0),
                    'unchanged_count' => $locked->unchanged_count + $results->get(DataImportRowResult::Skipped->value, 0),
                    'failed_count' => $locked->failed_count + $results->get(DataImportRowResult::Failed->value, 0),
                    'heartbeat_at' => now(),
                ]);

                $hasMore = $locked->rows()->where('result', DataImportRowResult::Pending)->exists();

                if (! $hasMore) {
                    $manager->close($locked, DataImportStatus::Completed);
                }
            },
        );

        if ($hasMore) {
            self::dispatch($this->importId);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $import = DataImport::query()->find($this->importId);

        if ($import !== null) {
            app(DataImportManager::class)->fail($import, DataImportFailure::Interrupted);
        }
    }
}
