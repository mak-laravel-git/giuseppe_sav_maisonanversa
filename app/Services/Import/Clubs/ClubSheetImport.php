<?php

namespace App\Services\Import\Clubs;

use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithReadFilter;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * How a CSV club file is read: its cells stay text, so a phone number keeps its
 * "+" and a postal code its leading zero. The size guard also serves workbooks.
 */
class ClubSheetImport implements IReadFilter, WithCustomCsvSettings, WithCustomValueBinder, WithHeadingRow, WithMultipleSheets, WithReadFilter
{
    /** Cells below this row are not read; seeing one means the file is too long. */
    public const LAST_ROW = 20000;

    private const LAST_COLUMN = 50;

    public bool $overflowed = false;

    public function __construct(private readonly string $delimiter = ',') {}

    /**
     * @return array<int, self>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    /**
     * @return array<string, string>
     */
    public function getCsvSettings(): array
    {
        // Excel never escapes with a backslash, so a note may end with one.
        return [
            'delimiter' => $this->delimiter,
            'escape_character' => '',
        ];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

        return true;
    }

    public function readFilter(): IReadFilter
    {
        return $this;
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool
    {
        if ($row > self::LAST_ROW) {
            $this->overflowed = true;

            return false;
        }

        return Coordinate::columnIndexFromString($columnAddress) <= self::LAST_COLUMN;
    }
}
