<?php

namespace App\Services\Import\Clubs;

use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;

/**
 * An .xlsx file, where a cell may hold a formula whose result is meant. Formulas
 * in a CSV file are never calculated.
 */
final class ClubWorkbookImport extends ClubSheetImport implements WithCalculatedFormulas {}
