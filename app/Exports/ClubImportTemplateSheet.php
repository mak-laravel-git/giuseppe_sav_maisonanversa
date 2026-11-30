<?php

namespace App\Exports;

use App\Services\Import\Clubs\ClubSheetColumns;
use App\Services\Import\Clubs\ClubSheetReader;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * The sheet to fill in: column names only. The id belongs to exports.
 */
class ClubImportTemplateSheet extends ClubSheetExport implements FromArray, WithEvents, WithHeadings, WithTitle
{
    /** Excel would drop the leading zero or "+" of these when typed as numbers. */
    private const TEXT_COLUMNS = ['postal_code', 'phone'];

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
                foreach (self::TEXT_COLUMNS as $column) {
                    $letter = Coordinate::stringFromColumnIndex((int) array_search($column, $this->headings(), true) + 1);

                    $event->sheet->getDelegate()
                        ->getStyle($letter.'2:'.$letter.(ClubSheetReader::MAX_ROWS + 1))
                        ->getNumberFormat()
                        ->setFormatCode(NumberFormat::FORMAT_TEXT);
                }
            },
        ];
    }
}
