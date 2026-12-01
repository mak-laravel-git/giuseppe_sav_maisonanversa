<?php

namespace App\Exports;

use App\Services\Import\Clubs\ClubSheetReader;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Base for the club spreadsheets. Every value is written as text, so nothing a
 * visitor typed runs as a formula and phone numbers keep their "+".
 */
abstract class ClubSheetExport implements ShouldAutoSize, WithCustomValueBinder, WithStyles
{
    /** A semicolon and a byte order mark open correctly in Belgian Excel. */
    protected const CSV_SETTINGS = [
        'delimiter' => ';',
        'use_bom' => true,
    ];

    /** Excel would drop the leading zero or "+" of these when typed as numbers. */
    private const TEXT_COLUMNS = ['postal_code', 'phone'];

    public function bindValue(Cell $cell, $value): bool
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }

    /**
     * Keep what somebody types later as text too, down to the last row an import
     * accepts.
     *
     * @param  list<string>  $headings
     */
    protected function formatTextColumns(Worksheet $sheet, array $headings): void
    {
        foreach (self::TEXT_COLUMNS as $column) {
            $letter = Coordinate::stringFromColumnIndex((int) array_search($column, $headings, true) + 1);

            $sheet->getStyle($letter.'2:'.$letter.(ClubSheetReader::MAX_ROWS + 1))
                ->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
    }
}
