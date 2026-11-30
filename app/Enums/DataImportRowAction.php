<?php

namespace App\Enums;

/**
 * What the preview decided a row of an import file will do.
 */
enum DataImportRowAction: string
{
    case Create = 'create';
    case Update = 'update';
    case Unchanged = 'unchanged';
    case Error = 'error';

    /**
     * English i18n key the frontend passes to t().
     */
    public function label(): string
    {
        return match ($this) {
            self::Create => 'New',
            self::Update => 'Update',
            self::Unchanged => 'No changes',
            self::Error => 'Error',
        };
    }
}
