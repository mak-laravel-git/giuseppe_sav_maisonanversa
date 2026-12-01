<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The Excel sample: example clubs and the instructions.
 */
class ClubImportSampleExport implements WithMultipleSheets
{
    /**
     * @return list<ClubSheetExport>
     */
    public function sheets(): array
    {
        return [new ClubImportSampleSheet, new ClubImportInstructionsSheet];
    }
}
