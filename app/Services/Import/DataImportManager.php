<?php

namespace App\Services\Import;

use App\Enums\DataImportFailure;
use App\Enums\DataImportStatus;
use App\Models\DataImport;
use App\Models\DataImportRow;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * The only place that moves an import from one state to the next. Every change
 * re-reads the row under a lock, so two requests or a request and a queue worker
 * cannot both act on the same state.
 */
class DataImportManager
{
    /** An unconfirmed preview gives up its place after this long. */
    public const PREVIEW_MINUTES = 60;

    /** A running import without progress for this long is dead. */
    public const STALLED_MINUTES = 15;

    private const ROW_RETENTION_DAYS = 30;

    private const DISK = 'local';

    private const DIRECTORY = 'imports';

    /**
     * Open an import and hand its file to the queue.
     *
     * @param  Closure(DataImport): void  $dispatch
     * @return DataImport|null null while another import of this type is open.
     *
     * @throws Throwable when the file cannot be stored or queued; the place is freed first.
     */
    public function start(User $user, UploadedFile $file, string $type, Closure $dispatch): ?DataImport
    {
        $this->releaseStale();

        try {
            $import = DataImport::query()->create([
                'type' => $type,
                'active_key' => $type,
                'status' => DataImportStatus::Validating,
                'user_id' => $user->id,
                'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
                'heartbeat_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        $this->guard($import, function (DataImport $import) use ($file, $dispatch): void {
            $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
            $path = $file->storeAs(self::DIRECTORY, $import->id.'-'.Str::random(32).'.'.$extension, self::DISK);

            throw_if($path === false, RuntimeException::class, 'The import file could not be stored.');

            $import->update(['file_path' => $path]);
            $dispatch($import);
        });

        return $import->refresh();
    }

    /**
     * Start writing a previewed import. Only the first confirmation counts.
     *
     * @param  Closure(DataImport): void  $dispatch
     */
    public function confirm(DataImport $import, Closure $dispatch): bool
    {
        $confirmed = $this->transition($import, [DataImportStatus::Ready], function (DataImport $locked): void {
            $locked->fill([
                'status' => DataImportStatus::Queued,
                'confirmed_at' => now(),
                'heartbeat_at' => now(),
            ]);
        });

        if ($confirmed) {
            $this->guard($import, $dispatch);
        }

        return $confirmed;
    }

    public function cancel(DataImport $import): bool
    {
        return $this->finish($import, DataImportStatus::Cancelled);
    }

    /**
     * @param  array<string, string|int>  $parameters
     */
    public function fail(DataImport $import, DataImportFailure $failure, array $parameters = []): bool
    {
        return $this->finish($import, DataImportStatus::Failed, function (DataImport $locked) use ($failure, $parameters): void {
            $locked->failure_reason = $failure->value;
            $locked->meta = [...(array) $locked->meta, 'failure_parameters' => $parameters];
        });
    }

    /**
     * Apply a change to an import that is still in one of the given states.
     * The change is dropped when the callback returns false.
     *
     * @param  list<DataImportStatus>  $from
     * @param  Closure(DataImport): mixed  $change
     */
    public function transition(DataImport $import, array $from, Closure $change): bool
    {
        return DB::transaction(function () use ($import, $from, $change): bool {
            $locked = DataImport::query()->lockForUpdate()->find($import->getKey());

            if ($locked === null || ! in_array($locked->status, $from, true) || $change($locked) === false) {
                return false;
            }

            $locked->save();

            return true;
        });
    }

    /**
     * Mark a locked import as ended, which frees the place for the next one.
     * The caller saves the model.
     */
    public function close(DataImport $import, DataImportStatus $status): void
    {
        $import->fill([
            'status' => $status,
            'active_key' => null,
            'file_path' => null,
            'finished_at' => now(),
        ]);
    }

    public function deleteFile(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * End abandoned previews and imports whose worker died.
     */
    public function releaseStale(): int
    {
        $released = 0;
        $previewCutoff = now()->subMinutes(self::PREVIEW_MINUTES);
        $stalledCutoff = now()->subMinutes(self::STALLED_MINUTES);

        foreach (DataImport::query()->active()->get() as $import) {
            $preview = $import->status === DataImportStatus::Ready;
            $cutoff = $preview ? $previewCutoff : $stalledCutoff;

            if ($import->heartbeat_at !== null && $import->heartbeat_at->greaterThan($cutoff)) {
                continue;
            }

            // Checked again under the lock: the worker may just have reported progress.
            $released += (int) $this->finish(
                $import,
                $preview ? DataImportStatus::Expired : DataImportStatus::Failed,
                function (DataImport $locked) use ($import, $preview): bool {
                    if ($locked->status !== $import->status || $locked->heartbeat_at?->notEqualTo($import->heartbeat_at)) {
                        return false;
                    }

                    if (! $preview) {
                        $locked->failure_reason = DataImportFailure::Stalled->value;
                    }

                    return true;
                },
            );
        }

        return $released;
    }

    /**
     * Rows hold contact details, so they are not kept for ever. The summary stays.
     */
    public function prune(): void
    {
        DataImportRow::query()
            ->whereIn('data_import_id', DataImport::query()
                ->where('finished_at', '<', now()->subDays(self::ROW_RETENTION_DAYS))
                ->select('id'))
            ->delete();

        $disk = Storage::disk(self::DISK);
        $inUse = DataImport::query()->whereNotNull('file_path')->pluck('file_path')->all();

        foreach ($disk->files(self::DIRECTORY) as $path) {
            if (! in_array($path, $inUse, true) && $disk->lastModified($path) < now()->subDay()->getTimestamp()) {
                $disk->delete($path);
            }
        }
    }

    /**
     * @param  (Closure(DataImport): mixed)|null  $change
     */
    private function finish(DataImport $import, DataImportStatus $status, ?Closure $change = null): bool
    {
        $file = null;

        $finished = $this->transition(
            $import,
            DataImportStatus::active(),
            function (DataImport $locked) use ($status, $change, &$file): bool {
                if ($change !== null && $change($locked) === false) {
                    return false;
                }

                $file = $locked->file_path;
                $this->close($locked, $status);

                return true;
            },
        );

        if ($finished) {
            $this->deleteFile($file);
        }

        return $finished;
    }

    /**
     * An import that cannot be handed to the queue must not keep the place.
     *
     * @param  Closure(DataImport): void  $work
     */
    private function guard(DataImport $import, Closure $work): void
    {
        try {
            $work($import);
        } catch (Throwable $exception) {
            $this->fail($import, DataImportFailure::Interrupted);

            throw $exception;
        }
    }
}
