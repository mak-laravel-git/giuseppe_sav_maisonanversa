<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

/**
 * What a delivery address needs before a parcel can go there, and the address a
 * member used last.
 */
final class ShippingAddress
{
    /**
     * A street needs a name and a house number. Many Irish houses have no number;
     * there the Eircode alone points at the door.
     */
    public static function isCompleteStreet(string $line, string $country): bool
    {
        if (preg_match('/\p{L}{2}/u', $line) !== 1) {
            return false;
        }

        return strtoupper($country) === 'IE' || preg_match('/\d/', $line) === 1;
    }

    /**
     * The address of the member's latest paid order that can still be delivered to.
     * Matched on the account only, never on an email address.
     *
     * @return array{phone: string, shipping_line1: string, shipping_line2: string, shipping_city: string, shipping_postal_code: string, shipping_country: string}|null
     */
    public static function lastUsedBy(?User $user): ?array
    {
        if ($user === null || ! $user->isCustomer()) {
            return null;
        }

        $countries = array_keys((array) config('maison.checkout.shipping_countries', []));

        $order = Order::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [...OrderStatus::fulfillment(), OrderStatus::Refunded])
            ->latest('id')
            ->limit(5)
            ->get()
            ->first(function (Order $order) use ($countries): bool {
                $address = $order->shippingAddress();

                return $address['city'] !== ''
                    && in_array($address['country'], $countries, true)
                    && self::isCompleteStreet($address['line1'], $address['country'])
                    && PostalCode::normalize($address['country'], $address['postal_code']) !== null;
            });

        if ($order === null) {
            return null;
        }

        return [
            'phone' => (string) ($order->phone ?? ''),
            'shipping_line1' => (string) $order->shipping_line1,
            'shipping_line2' => (string) ($order->shipping_line2 ?? ''),
            'shipping_city' => (string) $order->shipping_city,
            'shipping_postal_code' => (string) PostalCode::normalize((string) $order->shipping_country, (string) $order->shipping_postal_code),
            'shipping_country' => (string) $order->shipping_country,
        ];
    }
}
