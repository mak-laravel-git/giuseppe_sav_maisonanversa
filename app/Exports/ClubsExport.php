<?php

namespace App\Exports;

use App\Enums\ClubStatus;
use App\Models\Club;
use App\Services\Import\Clubs\ClubSheetColumns;
use App\Support\SpreadsheetText;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Every club, in the columns the import reads. `visibility` is for information
 * only.
 */
class ClubsExport extends ClubSheetExport implements FromQuery, WithCustomCsvSettings, WithEvents, WithHeadings, WithMapping
{
    public function __construct(private readonly bool $csv = false) {}

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                if (! $this->csv) {
                    $this->formatTextColumns($event->sheet->getDelegate(), $this->headings());
                }
            },
        ];
    }

    /**
     * @return Builder<Club>
     */
    public function query(): Builder
    {
        return Club::query()
            ->without('translations')
            ->where('status', '!=', ClubStatus::Merged)
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [...ClubSheetColumns::COLUMNS, ...ClubSheetColumns::READ_ONLY];
    }

    /**
     * @param  Club  $club
     * @return list<string>
     */
    public function map($club): array
    {
        $values = [...array_values(ClubSheetColumns::values($club)), $club->status->value];

        // A workbook stores text as text; a CSV file needs the formula guard.
        return $this->csv ? array_map(SpreadsheetText::escape(...), $values) : $values;
    }

    /**
     * A semicolon and a byte order mark open correctly in Belgian Excel.
     *
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ';',
            'use_bom' => true,
        ];
    }
}
