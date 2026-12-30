<?php

namespace App\Support;

/**
 * The parcel carriers we can link to. A carrier is stored by its key; anything
 * else is the name of a carrier typed by hand, for which we know no link.
 */
final class Carrier
{
    /** @var array<string, string> */
    public const NAMES = [
        'bpost' => 'bpost',
        'postnl' => 'PostNL',
        'dhl' => 'DHL',
        'dpd' => 'DPD',
        'gls' => 'GLS',
        'ups' => 'UPS',
        'mondial_relay' => 'Mondial Relay',
    ];

    public static function label(?string $carrier): ?string
    {
        if (blank($carrier)) {
            return null;
        }

        return self::NAMES[self::key($carrier) ?? ''] ?? trim((string) $carrier);
    }

    /**
     * Recognises a known carrier in what was typed: "DHL Express", "Bpost", "Mondial Relay".
     */
    public static function key(?string $carrier): ?string
    {
        $typed = (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $carrier));

        foreach (array_keys(self::NAMES) as $key) {
            if ($typed !== '' && str_starts_with($typed, str_replace('_', '', $key))) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The carrier's public page for a parcel. Some carriers want the postal code
     * and country the parcel goes to as well.
     */
    public static function trackingUrl(
        ?string $carrier,
        ?string $trackingNumber,
        string $locale,
        ?string $postalCode = null,
        ?string $country = null,
    ): ?string {
        $number = (string) preg_replace('/\s+/', '', (string) $trackingNumber);

        if ($number === '') {
            return null;
        }

        $postalCode = str_replace(' ', '', (string) $postalCode);
        $country = strtoupper((string) $country) ?: 'BE';

        return match (self::key($carrier)) {
            'bpost' => 'https://track.bpost.cloud/btr/web/#/search?'.self::query([
                'lang' => $locale, 'itemCode' => $number, 'postalCode' => $postalCode,
            ]),
            'postnl' => 'https://postnl.nl/tracktrace/?'.self::query([
                'L' => strtoupper($locale), 'B' => $number, 'P' => $postalCode, 'D' => $country, 'T' => 'C',
            ]),
            'dhl' => 'https://www.dhl.com/be-'.$locale.'/home/tracking.html?'.self::query([
                'tracking-id' => $number, 'submit' => '1',
            ]),
            'dpd' => 'https://www.dpdgroup.com/be/mydpd/my-parcels/search?'.self::query([
                'lang' => $locale, 'parcelNumber' => $number,
            ]),
            'gls' => $postalCode !== ''
                ? 'https://gls-group.eu/track/'.rawurlencode($number).'/postalcode/'.rawurlencode($postalCode)
                : 'https://gls-group.eu/track/'.rawurlencode($number),
            'ups' => 'https://www.ups.com/track?'.self::query(['tracknum' => $number]),
            'mondial_relay' => 'https://www.mondialrelay.fr/suivi-de-colis/?'.self::query([
                'numeroExpedition' => $number, 'codePostal' => $postalCode,
            ]),
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (string $key, string $label): array => ['value' => $key, 'label' => $label],
            array_keys(self::NAMES),
            array_values(self::NAMES),
        );
    }

    /**
     * @param  array<string, string>  $values
     */
    private static function query(array $values): string
    {
        return http_build_query(array_filter($values, fn (string $value): bool => $value !== ''), '', '&', PHP_QUERY_RFC3986);
    }
}
