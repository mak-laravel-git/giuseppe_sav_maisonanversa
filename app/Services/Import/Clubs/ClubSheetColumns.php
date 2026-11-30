<?php

namespace App\Services\Import\Clubs;

use App\Enums\SessionSport;
use App\Models\Club;

/**
 * The columns of the club spreadsheet, shared by the template, the export and
 * the import so that an exported file reads back without any change.
 */
final class ClubSheetColumns
{
    public const COLUMNS = [
        'id',
        'name',
        'sport',
        'street',
        'postal_code',
        'city',
        'country',
        'website',
        'email',
        'phone',
        'instagram',
        'number_of_courts',
        'status',
        'notes',
    ];

    public const REQUIRED = ['name', 'sport', 'city'];

    /** Written by the export for information; the import skips them. */
    public const READ_ONLY = ['visibility'];

    public const BOTH_SPORTS = 'both';

    /**
     * Sheet column to club attribute, where the two differ. The sheet's status
     * is the staff's own follow-up note and never changes visibility.
     */
    public const ATTRIBUTES = [
        'sport' => 'sports',
        'status' => 'outreach_status',
    ];

    /**
     * A club as its spreadsheet cells.
     *
     * @return array<string, string>
     */
    public static function values(Club $club): array
    {
        $values = [];

        foreach (self::COLUMNS as $column) {
            $values[$column] = $column === 'sport'
                ? self::sport((array) $club->sports)
                : trim(str_replace("\r\n", "\n", (string) $club->getAttribute(self::ATTRIBUTES[$column] ?? $column)));
        }

        return $values;
    }

    /**
     * @param  list<string>  $sports
     */
    private static function sport(array $sports): string
    {
        $known = array_values(array_intersect(array_column(SessionSport::cases(), 'value'), $sports));

        return count($known) > 1 ? self::BOTH_SPORTS : ($known[0] ?? '');
    }
}
