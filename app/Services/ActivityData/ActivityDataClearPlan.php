<?php

namespace App\Services\ActivityData;

/**
 * Every row and file that clearing the activity data would remove. The dry run
 * prints it and the execution applies exactly it.
 */
final readonly class ActivityDataClearPlan
{
    /**
     * Tables whose rows people wrote themselves. A new or removed row in one of
     * these changes the plan code. Likes, read markers and notifications are
     * throwaway and left out on purpose.
     */
    private const REVIEWED_TABLES = [
        'community_posts', 'community_comments', 'community_sessions', 'community_session_messages',
        'community_events', 'event_rsvps', 'inquiries', 'newsletter_subscribers',
        'product_notify_requests',
    ];

    /**
     * @param  string  $target  The installation this plan was built on.
     * @param  array<string, list<int|string>>  $rows  Table => ids to delete, children before parents.
     * @param  array<string, int>  $kept  Table => rows that must still be there afterwards.
     * @param  list<string>  $uploads  Files on the public disk to back up and delete.
     * @param  list<string>  $skippedUploads  Stored paths outside the upload folders. Never touched.
     * @param  list<array{type: string, action: string, rows: int}>  $inquiryTypes
     * @param  list<array{source: string, status: string, rows: int}>  $subscribers
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $target,
        public array $rows,
        public array $kept,
        public array $uploads,
        public array $skippedUploads,
        public array $inquiryTypes,
        public array $subscribers,
        public array $warnings,
    ) {}

    public function isEmpty(): bool
    {
        return $this->totalRows() === 0;
    }

    public function totalRows(): int
    {
        return array_sum(array_map(count(...), $this->rows));
    }

    /**
     * @return list<int|string>
     */
    public function sessionIds(): array
    {
        return $this->rows['community_sessions'];
    }

    /**
     * Fingerprint of the reviewed rows. It also names the installation, so a
     * code from a local or staging dry run never applies to the live site.
     */
    public function code(): string
    {
        $fingerprint = [
            $this->target,
            array_map(fn (string $table): array => $this->rows[$table], self::REVIEWED_TABLES),
        ];

        return substr(hash('sha256', json_encode($fingerprint, JSON_THROW_ON_ERROR)), 0, 12);
    }
}
