<?php

namespace App\Exports;

use App\Enums\ClubImportError;
use App\Enums\DataImportRowAction;
use App\Enums\DataImportRowResult;
use App\Models\DataImport;
use App\Models\DataImportRow;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * The rows of an import that were not written, with the reason, to correct in
 * the original file.
 */
class ClubImportErrorsExport extends ClubSheetExport implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(private readonly DataImport $import) {}

    /**
     * @return HasMany<DataImportRow, DataImport>
     */
    public function query(): HasMany
    {
        return $this->import->rows()
            ->where(fn ($query) => $query
                ->where('action', DataImportRowAction::Error)
                ->orWhere('result', DataImportRowResult::Failed))
            ->orderBy('line_number');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [__('Line'), __('Name'), __('City'), __('Problem')];
    }

    /**
     * @param  DataImportRow  $row
     * @return list<string|int>
     */
    public function map($row): array
    {
        return [
            $row->line_number,
            (string) ($row->meta['name'] ?? ''),
            (string) ($row->meta['city'] ?? ''),
            implode(' ', ClubImportError::messages((array) $row->errors)),
        ];
    }
}
