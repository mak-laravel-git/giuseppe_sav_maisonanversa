<?php

namespace App\Enums;

/**
 * Why a whole import file stopped.
 */
enum DataImportFailure: string
{
    case UnreadableFile = 'unreadable_file';
    case MissingColumns = 'missing_columns';
    case EmptyFile = 'empty_file';
    case TooManyRows = 'too_many_rows';
    case Stalled = 'stalled';
    case Interrupted = 'interrupted';

    /**
     * @param  array<string, string|int>  $parameters
     */
    public function message(array $parameters = []): string
    {
        return match ($this) {
            self::UnreadableFile => __('The file could not be read. Upload an .xlsx or .csv file.', $parameters),
            self::MissingColumns => __('The first row is missing these columns: :columns.', $parameters),
            self::EmptyFile => __('The file has no rows below the column names.', $parameters),
            self::TooManyRows => __('The file has more than :max rows, or empty formatted rows far below the data. Split it or delete those rows.', $parameters),
            self::Stalled => __('The import stopped making progress. Check that the queue worker is running, then upload the file again.', $parameters),
            self::Interrupted => __('The import stopped because of an error. Upload the file again; rows that were already imported are not duplicated.', $parameters),
        };
    }
}
