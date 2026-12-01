<?php

namespace App\Enums;

/**
 * Lifecycle of one export file: queued → processing → completed → expired, or
 * failed.
 */
enum DataExportStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Expired = 'expired';

    /**
     * States in which a queue worker is expected to be making the file.
     *
     * @return list<self>
     */
    public static function running(): array
    {
        return [self::Queued, self::Processing];
    }

    public function isRunning(): bool
    {
        return in_array($this, self::running(), true);
    }

    /**
     * English i18n key the frontend passes to t().
     */
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Processing => 'Preparing the file',
            self::Completed => 'Ready to download',
            self::Failed => 'Failed',
            self::Expired => 'Expired',
        };
    }
}
