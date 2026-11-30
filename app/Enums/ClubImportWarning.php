<?php

namespace App\Enums;

/**
 * Something worth checking in a row that is still imported.
 */
enum ClubImportWarning: string
{
    case PhoneWithoutPrefix = 'phone_without_prefix';

    public function message(): string
    {
        return match ($this) {
            self::PhoneWithoutPrefix => __('The phone number does not start with + or 0. Check that nothing was cut off.'),
        };
    }
}
