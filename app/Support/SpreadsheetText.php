<?php

namespace App\Support;

/**
 * Keeps text that a spreadsheet program would run as a formula harmless in a
 * CSV file, and reads it back unchanged.
 */
final class SpreadsheetText
{
    /** A formula starter, possibly behind apostrophes that were already there. */
    private const FORMULA_START = '[=+\-@\t\r]';

    public static function escape(string $value): string
    {
        return preg_match("/^'*".self::FORMULA_START.'/', $value) === 1 ? "'".$value : $value;
    }

    public static function unescape(string $value): string
    {
        return preg_match("/^'+".self::FORMULA_START.'/', $value) === 1 ? substr($value, 1) : $value;
    }
}
