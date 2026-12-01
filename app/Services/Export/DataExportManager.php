<?php

namespace App\Services\Export;

use App\Enums\DataExportStatus;
use App\Enums\NotificationType;
use App\Models\DataExport;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The only place that moves an export from one state to the next, and the one
 * that tells its owner how it ended. Every change re-reads the row under a lock,
 * so a queue worker and the scheduler cannot both end the same export.
 */
class DataExportManager
{
    /** How long a finished file can be downloaded. */
    public const RETENTION_HOURS = 24;

    /** An export without progress for this long is dead. */
    public const STALLED_MINUTES = 15;

    /** A running export that is silent for this long probably has no worker. */
    public const SILENT_SECONDS = 60;

    private const DISK = 'local';

    private const DIRECTORY = 'exports';

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Open an export and hand it to the queue.
     *
     * @param  Closure(DataExport): void  $dispatch
     * @return DataExport|null null while this person already waits for the same file.
     *
     * @throws Throwable when the export cannot be queued; it is marked as failed first.
     */
    public function start(User $user, string $type, string $format, string $locale, Closure $dispatch): ?DataExport
    {
        $this->releaseStale();

        try {
            $export = DataExport::query()->create([
                'type' => $type,
                'format' => $format,
                'active_key' => "{$type}:{$format}:{$user->id}",
                'status' => DataExportStatus::Queued,
                'user_id' => $user->id,
                'locale' => $locale,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        try {
            $dispatch($export);
        } catch (Throwable $exception) {
            $this->fail($export);

            throw $exception;
        }

        return $export->refresh();
    }

    /**
     * Claim an export for the worker. A retried job claims it again.
     */
    public function begin(DataExport $export): bool
    {
        return $this->transition($export, DataExportStatus::running(), [
            'status' => DataExportStatus::Processing,
        ]);
    }

    /**
     * A new, unguessable place for the file of an export.
     */
    public function newPath(DataExport $export): string
    {
        return self::DIRECTORY.'/'.$export->id.'-'.Str::random(32).'.'.$export->format;
    }

    /**
     * Publish a written file. The file is thrown away when the export was ended
     * in the meantime.
     */
    public function complete(DataExport $export, string $path, int $rowCount): bool
    {
        $completed = $this->transition($export, [DataExportStatus::Processing], [
            'status' => DataExportStatus::Completed,
            'active_key' => null,
            'file_path' => $path,
            'row_count' => $rowCount,
            'finished_at' => now(),
            'expires_at' => now()->addHours(self::RETENTION_HOURS),
        ]);

        if (! $completed) {
            Storage::disk(self::DISK)->delete($path);

            return false;
        }

        $export->refresh();

        $this->notify(
            $export,
            NotificationType::Success,
            'Your club export is ready',
            $export->format === DataExport::FORMAT_CSV
                ? 'The CSV file with the clubs is ready. It is deleted after 24 hours.'
                : 'The Excel file with the clubs is ready. It is deleted after 24 hours.',
            route('admin.clubs.exports.download', ['locale' => $export->locale, 'dataExport' => $export->id], false),
            'Download file',
        );

        return true;
    }

    public function fail(DataExport $export): bool
    {
        $failed = $this->transition($export, DataExportStatus::running(), [
            'status' => DataExportStatus::Failed,
            'active_key' => null,
            'finished_at' => now(),
        ]);

        if ($failed) {
            $this->notify(
                $export,
                NotificationType::Warning,
                'Your club export failed',
                'The file could not be made. Start the export again on the clubs page.',
                route('admin.clubs.index', ['locale' => $export->locale], false),
                'View clubs',
            );
        }

        return $failed;
    }

    /**
     * End exports whose worker died or never came.
     */
    public function releaseStale(): int
    {
        return DataExport::query()
            ->whereIn('status', DataExportStatus::running())
            ->where('updated_at', '<=', now()->subMinutes(self::STALLED_MINUTES))
            ->get()
            ->filter(fn (DataExport $export): bool => $this->fail($export))
            ->count();
    }

    /**
     * Delete files that are past their time, and files no export points to.
     */
    public function prune(): int
    {
        $disk = Storage::disk(self::DISK);

        $expired = DataExport::query()
            ->where('status', DataExportStatus::Completed)
            ->where('expires_at', '<=', now())
            ->get();

        foreach ($expired as $export) {
            if ($export->file_path !== null) {
                $disk->delete($export->file_path);
            }

            $export->update(['status' => DataExportStatus::Expired, 'file_path' => null]);
        }

        $inUse = DataExport::query()->whereNotNull('file_path')->pluck('file_path')->all();

        foreach ($disk->files(self::DIRECTORY) as $path) {
            // A file being written has no export pointing to it yet.
            if (! in_array($path, $inUse, true) && $disk->lastModified($path) < now()->subHour()->getTimestamp()) {
                $disk->delete($path);
            }
        }

        return $expired->count();
    }

    /**
     * @param  list<DataExportStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    private function transition(DataExport $export, array $from, array $attributes): bool
    {
        return DB::transaction(function () use ($export, $from, $attributes): bool {
            $locked = DataExport::query()->lockForUpdate()->find($export->getKey());

            if ($locked === null || ! in_array($locked->status, $from, true)) {
                return false;
            }

            $locked->fill($attributes);
            // A retried job changes nothing but must still count as progress.
            $locked->updated_at = now();
            $locked->save();

            return true;
        });
    }

    /**
     * The title and message are English dictionary keys; the inbox translates them.
     */
    private function notify(
        DataExport $export,
        NotificationType $type,
        string $title,
        string $message,
        string $url,
        string $linkLabel,
    ): void {
        if ($export->user_id === null) {
            return;
        }

        // The export has already ended; a notification problem must not undo that.
        rescue(fn () => $this->notifications->send(
            [$export->user_id],
            $type,
            $title,
            $message,
            ['link_url' => $url, 'link_label' => $linkLabel],
        ));
    }
}
