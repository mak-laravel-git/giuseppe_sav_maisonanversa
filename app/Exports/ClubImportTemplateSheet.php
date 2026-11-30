<?php

namespace App\Exports;

use App\Services\Import\Clubs\ClubSheetColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * The sheet to fill in: column names only. The id belongs to exports.
 */
class ClubImportTemplateSheet extends ClubSheetExport implements FromArray, WithEvents, WithHeadings, WithTitle
{
    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return array_values(array_diff(ClubSheetColumns::COLUMNS, ['id']));
    }

    public function title(): string
    {
        return 'Clubs';
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $this->formatTextColumns($event->sheet->getDelegate(), $this->headings());
            },
        ];
    }
}
