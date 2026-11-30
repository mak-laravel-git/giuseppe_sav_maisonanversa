<?php

namespace App\Enums;

/**
 * Lifecycle of one uploaded import file:
 * validating → ready → queued → processing → completed, or ended early.
 */
enum DataImportStatus: string
{
    case Validating = 'validating';
    case Ready = 'ready';
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /**
     * States that still block a new import of the same type.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Validating, self::Ready, self::Queued, self::Processing];
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /**
     * States in which a queue worker is expected to be busy with the import.
     */
    public function isRunning(): bool
    {
        return in_array($this, [self::Validating, self::Queued, self::Processing], true);
    }

    /**
     * English i18n key the frontend passes to t().
     */
    public function label(): string
    {
        return match ($this) {
            self::Validating => 'Checking the file',
            self::Ready => 'Waiting for confirmation',
            self::Queued => 'Queued',
            self::Processing => 'Importing',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }
}
