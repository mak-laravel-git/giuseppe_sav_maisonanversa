<?php

namespace App\Enums;

/**
 * What happened to a row once the import ran. Pending rows still have to be written.
 */
enum DataImportRowResult: string
{
    case Pending = 'pending';
    case Created = 'created';
    case Updated = 'updated';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
