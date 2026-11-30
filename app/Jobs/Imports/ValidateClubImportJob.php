<?php

namespace App\Jobs\Imports;

use App\Enums\DataImportFailure;
use App\Enums\DataImportRowAction;
use App\Enums\DataImportStatus;
use App\Exceptions\ImportFileException;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Services\Import\Clubs\ClubImporter;
use App\Services\Import\Clubs\ClubSheetReader;
use App\Services\Import\DataImportManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Reads an uploaded club file and stores the preview of every row.
 */
class ValidateClubImportJob implements ShouldQueue
{
    use Queueable;

    private const INSERT_CHUNK = 500;

    /** Below the queue's 90 second retry_after, so a job never runs twice at once. */
    public int $timeout = 80;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $importId) {}

    public function handle(ClubSheetReader $reader, ClubImporter $importer, DataImportManager $manager): void
    {
        $import = DataImport::query()->find($this->importId);

        if ($import === null || $import->status !== DataImportStatus::Validating) {
            return;
        }

        $path = (string) $import->file_path;

        try {
            $sheet = $reader->read($path);
        } catch (ImportFileException $exception) {
            // Reading the same file again would give the same answer.
            $manager->fail($import, $exception->failure, $exception->parameters);

            return;
        }

        $rows = $importer->analyze($sheet['rows'], $sheet['broken']);

        $stored = $manager->transition(
            $import,
            [DataImportStatus::Validating],
            function (DataImport $locked) use ($rows, $sheet, $manager): void {
                $this->store($locked, $rows, $sheet['ignored']);

                if ($locked->actionable_rows === 0) {
                    $manager->close($locked, DataImportStatus::Completed);
                } else {
                    $locked->fill(['status' => DataImportStatus::Ready, 'file_path' => null]);
                }
            },
        );

        if ($stored) {
            $manager->deleteFile($path);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $import = DataImport::query()->find($this->importId);

        if ($import !== null) {
            app(DataImportManager::class)->fail($import, DataImportFailure::Interrupted);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $ignoredColumns
     */
    private function store(DataImport $import, array $rows, array $ignoredColumns): void
    {
        $import->rows()->delete();
        $now = now();

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            DataImportRow::query()->insert(array_map(
                fn (array $row): array => [
                    ...(new DataImportRow)->forceFill($row)->getAttributes(),
                    'data_import_id' => $import->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $chunk,
            ));
        }

        $actions = array_count_values(array_map(fn (array $row): string => $row['action']->value, $rows));
        $creates = $actions[DataImportRowAction::Create->value] ?? 0;
        $updates = $actions[DataImportRowAction::Update->value] ?? 0;

        $import->fill([
            'total_rows' => count($rows),
            'actionable_rows' => $creates + $updates,
            'processed_rows' => 0,
            'unchanged_count' => $actions[DataImportRowAction::Unchanged->value] ?? 0,
            'error_count' => $actions[DataImportRowAction::Error->value] ?? 0,
            'heartbeat_at' => $now,
            'meta' => [
                'create_rows' => $creates,
                'update_rows' => $updates,
                'live_rows' => count(array_filter($rows, fn (array $row): bool => $row['meta']['live'])),
                'ignored_columns' => $ignoredColumns,
            ],
        ]);
    }
}
