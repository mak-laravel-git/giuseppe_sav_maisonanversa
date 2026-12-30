<?php

namespace App\Support;

/**
 * Checks a postal code against the format of its country and writes it the way
 * that country's post does ("2018ab" becomes "2018 AB").
 */
final class PostalCode
{
    /**
     * Country => [pattern on the bare code, how to write it, an example].
     *
     * @var array<string, array{0: string, 1: string, 2: string}>
     */
    private const FORMATS = [
        'AT' => ['/^([1-9]\d{3})$/', '$1', '1010'],
        'BE' => ['/^([1-9]\d{3})$/', '$1', '2000'],
        'BG' => ['/^([1-9]\d{3})$/', '$1', '1000'],
        'HR' => ['/^([1-5]\d{4})$/', '$1', '10000'],
        'CY' => ['/^([1-9]\d{3})$/', '$1', '1010'],
        'CZ' => ['/^([1-7]\d{2})(\d{2})$/', '$1 $2', '110 00'],
        'DK' => ['/^(\d{4})$/', '$1', '1050'],
        'EE' => ['/^(\d{5})$/', '$1', '10111'],
        'FI' => ['/^(\d{5})$/', '$1', '00100'],
        'FR' => ['/^(\d{5})$/', '$1', '75001'],
        'DE' => ['/^(\d{5})$/', '$1', '10115'],
        'GR' => ['/^([1-8]\d{2})(\d{2})$/', '$1 $2', '105 57'],
        'HU' => ['/^([1-9]\d{3})$/', '$1', '1051'],
        'IE' => ['/^([AC-FHKNPRTV-Y]\d[\dW])([\dAC-FHKNPRTV-Y]{4})$/', '$1 $2', 'D02 X285'],
        'IT' => ['/^(\d{5})$/', '$1', '00184'],
        'LV' => ['/^(\d{4})$/', 'LV-$1', 'LV-1010'],
        'LT' => ['/^(\d{5})$/', 'LT-$1', 'LT-01100'],
        'LU' => ['/^([1-9]\d{3})$/', '$1', '1111'],
        'MT' => ['/^([A-Z]{3})(\d{4})$/', '$1 $2', 'VLT 1117'],
        'NL' => ['/^([1-9]\d{3})([A-Z]{2})$/', '$1 $2', '1012 AB'],
        'PL' => ['/^(\d{2})(\d{3})$/', '$1-$2', '00-001'],
        'PT' => ['/^([1-9]\d{3})(\d{3})$/', '$1-$2', '1100-148'],
        'RO' => ['/^(\d{6})$/', '$1', '010011'],
        'SK' => ['/^([089]\d{2})(\d{2})$/', '$1 $2', '811 01'],
        'SI' => ['/^([1-9]\d{3})$/', '$1', '1000'],
        'ES' => ['/^((?:0[1-9]|[1-4]\d|5[0-2])\d{3})$/', '$1', '28013'],
        'SE' => ['/^([1-9]\d{2})(\d{2})$/', '$1 $2', '111 20'],
    ];

    /**
     * The code as the country writes it, or null when it cannot be one of that
     * country. A country without a known format keeps what was typed.
     */
    public static function normalize(string $country, string $value): ?string
    {
        $format = self::FORMATS[strtoupper($country)] ?? null;

        if ($format === null) {
            return trim($value) !== '' ? trim($value) : null;
        }

        $bare = (string) preg_replace('/[\s.\-]+/u', '', mb_strtoupper(trim($value)));

        // "B-2000", "NL1012AB": the country in front is not part of the code.
        if (! in_array(strtoupper($country), ['IE', 'MT'], true)) {
            $bare = (string) preg_replace('/^[A-Z]{1,3}(?=\d)/', '', $bare);
        }

        return preg_match($format[0], $bare) === 1
            ? preg_replace($format[0], $format[1], $bare)
            : null;
    }

    public static function example(string $country): ?string
    {
        return self::FORMATS[strtoupper($country)][2] ?? null;
    }
}
