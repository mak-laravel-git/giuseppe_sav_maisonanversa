<?php

namespace App\Exports;

use App\Services\Import\Clubs\ClubSheetColumns;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * How to fill in each column, in the language of the person downloading it. The
 * import only reads the first sheet.
 */
class ClubImportInstructionsSheet extends ClubSheetExport implements FromArray, WithHeadings, WithTitle
{
    /**
     * @return array<int, array<int, string>>
     */
    public function array(): array
    {
        $hints = [
            'name' => __('Name of the club.'),
            'sport' => __('padel, tennis or both.'),
            'street' => __('Street and number.'),
            'postal_code' => __('Keep this column formatted as text.'),
            'city' => __('Use the same spelling every time.'),
            'country' => __('Two-letter code or country name. Empty means BE for a new club.'),
            'website' => __('Web address. Members can see it.'),
            'email' => __('Only staff can see this.'),
            'phone' => __('Keep this column formatted as text. Only staff can see it.'),
            'instagram' => __('@name or profile address. Only staff can see it.'),
            'number_of_courts' => __('Whole number from 0 to 200.'),
            'status' => __('Your own follow-up note. It does not change whether the club is visible.'),
            'notes' => __('Only staff can see this.'),
        ];

        $rows = [];

        foreach ($hints as $column => $hint) {
            $rows[] = [
                $column,
                in_array($column, ClubSheetColumns::REQUIRED, true) ? __('Yes') : __('No'),
                $hint,
            ];
        }

        $rows[] = ['', '', __('Empty cells keep what an existing club already has.')];

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [__('Column'), __('Required'), __('How to fill it in')];
    }

    public function title(): string
    {
        return __('Instructions');
    }
}
