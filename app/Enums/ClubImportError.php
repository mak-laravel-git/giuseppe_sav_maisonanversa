<?php

namespace App\Enums;

/**
 * Why one row of a club import file cannot be imported. Rows store the code, so
 * the message follows the language of whoever reads the report.
 */
enum ClubImportError: string
{
    case NameRequired = 'name_required';
    case CityRequired = 'city_required';
    case SportRequired = 'sport_required';
    case SportInvalid = 'sport_invalid';
    case CountryUnknown = 'country_unknown';
    case EmailInvalid = 'email_invalid';
    case WebsiteInvalid = 'website_invalid';
    case PhoneInvalid = 'phone_invalid';
    case InstagramInvalid = 'instagram_invalid';
    case CourtsInvalid = 'courts_invalid';
    case TooLong = 'too_long';
    case Formula = 'formula';
    case IdInvalid = 'id_invalid';
    case UnknownId = 'unknown_id';
    case IdMismatch = 'id_mismatch';
    case AmbiguousMatch = 'ambiguous_match';
    case DuplicateInFile = 'duplicate_in_file';
    case RecordMissing = 'record_missing';
    case WriteFailed = 'write_failed';

    /**
     * The stored errors of a row, in the current language.
     *
     * @param  array<int, array{code: string, parameters: array<string, string|int>}>  $errors
     * @return list<string>
     */
    public static function messages(array $errors): array
    {
        return array_values(array_map(
            fn (array $error): string => self::from($error['code'])->message($error['parameters']),
            $errors,
        ));
    }

    /**
     * @param  array<string, string|int>  $parameters
     */
    public function message(array $parameters = []): string
    {
        return match ($this) {
            self::NameRequired => __('Name is required.', $parameters),
            self::CityRequired => __('City is required.', $parameters),
            self::SportRequired => __('Sport is required for a new club.', $parameters),
            self::SportInvalid => __('Sport must be padel, tennis or both.', $parameters),
            self::CountryUnknown => __('Unknown country ":value". Use a two-letter code such as BE or NL.', $parameters),
            self::EmailInvalid => __('This is not a valid email address.', $parameters),
            self::WebsiteInvalid => __('This is not a valid website address.', $parameters),
            self::PhoneInvalid => __('The spreadsheet turned this phone number into a number. Format the column as text.', $parameters),
            self::InstagramInvalid => __('This is not a valid Instagram name.', $parameters),
            self::CourtsInvalid => __('Number of courts must be a whole number from 0 to 200.', $parameters),
            self::TooLong => __('The :column value is longer than :max characters.', $parameters),
            self::Formula => __('The :column cell holds a formula or a spreadsheet error. Type the value itself.', $parameters),
            self::IdInvalid => __('The id must be a number from an export.', $parameters),
            self::UnknownId => __('No club has this id.', $parameters),
            self::IdMismatch => __('This id belongs to a club with a different name and city.', $parameters),
            self::AmbiguousMatch => __('Several clubs have this name and city. Merge them first.', $parameters),
            self::DuplicateInFile => __('The same club is already on line :line.', $parameters),
            self::RecordMissing => __('The club was removed after the preview.', $parameters),
            self::WriteFailed => __('The club could not be saved.', $parameters),
        };
    }
}
