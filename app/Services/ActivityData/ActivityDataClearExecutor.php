<?php

namespace App\Services\ActivityData;

use App\Exceptions\ActivityDataClearException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Applies a reviewed plan. Backup, deletion and checks happen in one database
 * transaction; uploaded files are removed only after it has committed.
 *
 * Rows are deleted with the query builder on purpose: no model events run, so
 * nothing is emailed, broadcast, translated or sent to Brevo.
 */
class ActivityDataClearExecutor
{
    private const CHUNK = 500;

    public function __construct(private ActivityDataClearPlanner $planner) {}

    /**
     * @return array{plan: ActivityDataClearPlan, backup: string, problems: list<string>}
     *
     * @throws ActivityDataClearException when the data no longer matches the reviewed code, or a check fails. No row or file is removed then.
     */
    public function execute(string $reviewedCode): array
    {
        $backup = 'activity-data-clear/'.now()->format('Y-m-d_His');

        $plan = DB::transaction(function () use ($reviewedCode, $backup): ActivityDataClearPlan {
            $this->lock();

            $plan = $this->planner->build();

            if (! hash_equals($plan->code(), $reviewedCode)) {
                throw new ActivityDataClearException('The data changed since the dry run. Run the dry run again and review it. Nothing was changed.');
            }

            $this->backupRows($plan, "{$backup}/rows.json");
            $this->backupUploads($plan, "{$backup}/files");
            $this->delete($plan);
            $this->verify($plan);

            return $plan;
        });

        return [
            'plan' => $plan,
            'backup' => $backup,
            'problems' => $this->removeFiles($plan),
        ];
    }

    /**
     * Hold back new and changed rows until the transaction ends.
     */
    private function lock(): void
    {
        foreach (array_keys(ActivityDataClearPlanner::TARGET_TABLES) as $table) {
            $this->planner->targetRows($table)->lockForUpdate()->pluck('id');
        }
    }

    /**
     * Write every row that is about to be deleted to a private file.
     */
    private function backupRows(ActivityDataClearPlan $plan, string $path): void
    {
        $backup = [];

        foreach ($plan->rows as $table => $ids) {
            $backup[$table] = [];

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                array_push($backup[$table], ...DB::table($table)->whereIn('id', $chunk)->orderBy('id')->get()->all());
            }

            $this->ensure(count($backup[$table]) === count($ids), "the backup of {$table} is incomplete");
        }

        $contents = json_encode($backup, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $disk = Storage::disk('local');

        $this->ensure(
            $disk->put($path, $contents) && $disk->size($path) === strlen($contents),
            'the backup file could not be written (disk full or not writable?)',
        );

        @chmod($disk->path($path), 0600);
    }

    private function backupUploads(ActivityDataClearPlan $plan, string $directory): void
    {
        $source = Storage::disk('public');
        $target = Storage::disk('local');

        foreach ($plan->uploads as $path) {
            // A row can point at a file that is already gone; there is nothing to keep.
            if (! $source->exists($path)) {
                continue;
            }

            $stream = $source->readStream($path);

            $this->ensure(is_resource($stream), "{$path} could not be read for the backup");

            try {
                $copied = $target->writeStream("{$directory}/{$path}", $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }

            $this->ensure(
                $copied && $target->size("{$directory}/{$path}") === $source->size($path),
                "{$path} could not be backed up",
            );
        }
    }

    private function delete(ActivityDataClearPlan $plan): void
    {
        foreach ($plan->rows as $table => $ids) {
            $deleted = 0;

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                $deleted += $this->planner->targetRows($table)->whereIn('id', $chunk)->delete();
            }

            $this->ensure($deleted === count($ids), "{$table}: {$deleted} row(s) deleted, expected ".count($ids));

            // Checked before the parent table is touched, so no cascade can take an unlisted row.
            $this->ensure(
                $this->planner->targetRows($table)->lockForUpdate()->value('id') === null,
                "{$table} received new rows during the run",
            );
        }
    }

    /**
     * Last look before committing. Any surprise rolls everything back.
     */
    private function verify(ActivityDataClearPlan $plan): void
    {
        foreach ($plan->kept as $table => $count) {
            $actual = DB::table($table)->count();

            $this->ensure($actual === $count, "table {$table} has {$actual} row(s), expected {$count}");
        }
    }

    private function ensure(bool $condition, string $failure): void
    {
        if (! $condition) {
            throw new ActivityDataClearException("Check failed: {$failure}. The database was rolled back and no file was removed.");
        }
    }

    /**
     * Files cannot be rolled back, so this runs only after the commit. A
     * failure is reported and never undoes the database.
     *
     * @return list<string>
     */
    private function removeFiles(ActivityDataClearPlan $plan): array
    {
        $matchCardDisk = (string) config('maison.match_cards.disk');
        $removals = [];

        foreach ($plan->uploads as $path) {
            $removals[] = ['public', $path, false];
        }

        foreach ($plan->sessionIds() as $id) {
            $removals[] = ['public', "session-chat/{$id}", true];
            // Rendered images, not uploads: they are not part of the backup.
            $removals[] = [$matchCardDisk, "match-cards/{$id}", true];
        }

        $problems = [];

        foreach ($removals as [$diskName, $path, $isDirectory]) {
            try {
                $disk = Storage::disk($diskName);
                $removed = $isDirectory ? $disk->deleteDirectory($path) : $disk->delete($path);

                if (! $removed) {
                    $problems[] = "Could not delete {$diskName}:{$path}";
                }
            } catch (Throwable $exception) {
                $problems[] = "Could not delete {$diskName}:{$path} ({$exception->getMessage()})";
            }
        }

        return $problems;
    }
}
