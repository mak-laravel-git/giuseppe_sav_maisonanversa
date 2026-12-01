<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;

/**
 * The template sheet with three made-up clubs, to show what a filled in file
 * looks like. Also downloaded on its own as the CSV sample.
 */
class ClubImportSampleSheet extends ClubImportTemplateSheet implements WithCustomCsvSettings
{
    /**
     * No value starts with "+", "=" or "@", so the CSV file needs no formula guard.
     *
     * @return list<array<int, string>>
     */
    public function array(): array
    {
        $clubs = [
            [
                'name' => 'Example Padel Club',
                'sport' => 'padel',
                'street' => 'Voorbeeldstraat 1',
                'postal_code' => '2000',
                'city' => 'Antwerpen',
                'country' => 'BE',
                'website' => 'https://padel.example.com',
                'email' => 'padel@example.com',
                'phone' => '03 000 00 01',
                'instagram' => 'examplepadelclub',
                'number_of_courts' => '6',
                'status' => 'To contact',
                'notes' => 'Example row. Remove it before you import.',
            ],
            [
                'name' => 'Example Tennis Club',
                'sport' => 'tennis',
                'street' => 'Voorbeeldlaan 25',
                'postal_code' => '9000',
                'city' => 'Gent',
                'country' => 'BE',
                'website' => 'https://tennis.example.com',
                'email' => 'tennis@example.com',
                'phone' => '09 000 00 02',
                'number_of_courts' => '4',
                'notes' => 'Example row. Remove it before you import.',
            ],
            [
                // Only the required columns, to show that the others may stay empty.
                'name' => 'Example Racket Club',
                'sport' => 'both',
                'city' => 'Brussel',
            ],
        ];

        return array_map(
            fn (array $club): array => array_map(
                fn (string $column): string => $club[$column] ?? '',
                $this->headings(),
            ),
            $clubs,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getCsvSettings(): array
    {
        return self::CSV_SETTINGS;
    }
}
