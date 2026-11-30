<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ClubsExport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClubExportController extends Controller
{
    public function download(Request $request): BinaryFileResponse
    {
        $csv = $request->query('format') === 'csv';

        return Excel::download(
            new ClubsExport($csv),
            'maison-anversa-clubs-'.now()->format('Y-m-d').($csv ? '.csv' : '.xlsx'),
            $csv ? ExcelType::CSV : ExcelType::XLSX,
        );
    }
}
