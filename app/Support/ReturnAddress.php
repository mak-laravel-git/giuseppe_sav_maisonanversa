<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * Where customers send a return: the address fields of the site settings once
 * they are all filled in, else the free text used before, else the config.
 */
class ReturnAddress
{
    /** @var list<string> */
    public const FIELDS = [
        'return_name',
        'return_street',
        'return_house_number',
        'return_postal_code',
        'return_city',
        'return_country',
    ];

    public static function resolve(): string
    {
        $settings = SiteSetting::current();

        if (self::isComplete($settings)) {
            return implode("\n", [
                $settings->return_name,
                $settings->return_street.' '.$settings->return_house_number,
                $settings->return_postal_code.' '.$settings->return_city,
                self::countryName((string) $settings->return_country),
            ]);
        }

        $fromSettings = trim((string) ($settings->return_address ?? ''));

        if ($fromSettings !== '') {
            return $fromSettings;
        }

        return (string) config('maison.returns.return_address');
    }

    private static function countryName(string $code): string
    {
        return __((string) config('maison.checkout.shipping_countries.'.$code, $code));
    }

    public static function isComplete(?SiteSetting $settings = null): bool
    {
        $settings ??= SiteSetting::current();

        foreach (self::FIELDS as $field) {
            if (blank($settings->{$field})) {
                return false;
            }
        }

        return true;
    }

    /**
     * The carrier's page for a parcel on its way to us.
     */
    public static function trackingUrl(?string $carrier, ?string $trackingNumber): ?string
    {
        $settings = SiteSetting::current();

        return Carrier::trackingUrl(
            $carrier,
            $trackingNumber,
            app()->getLocale(),
            $settings->return_postal_code,
            $settings->return_country,
        );
    }
}
