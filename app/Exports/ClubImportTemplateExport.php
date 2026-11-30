<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The empty workbook staff fill in before an import.
 */
class ClubImportTemplateExport implements WithMultipleSheets
{
    /**
     * @return list<ClubSheetExport>
     */
    public function sheets(): array
    {
        return [new ClubImportTemplateSheet, new ClubImportInstructionsSheet];
    }
}
