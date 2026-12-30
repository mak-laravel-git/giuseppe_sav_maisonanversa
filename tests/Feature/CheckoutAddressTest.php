<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\PostalCode;
use App\Support\ShippingAddress;

test('checkout refuses an incomplete street or a postal code of another country', function (array $address, string $field) {
    $this->actingAs(User::factory()->create())
        ->post(localized('maison.checkout.store'), checkoutPayload($address))
        ->assertSessionHasErrors($field);

    expect(Order::query()->count())->toBe(0);
})->with([
    'a town as street' => [['shipping_line1' => 'Mol'], 'shipping_line1'],
    'no house number' => [['shipping_line1' => 'Meir'], 'shipping_line1'],
    'only a number' => [['shipping_line1' => '12'], 'shipping_line1'],
    'Belgian code with letters' => [['shipping_postal_code' => '2000 AB'], 'shipping_postal_code'],
    'Belgian code in the Netherlands' => [['shipping_country' => 'NL', 'shipping_postal_code' => '2000'], 'shipping_postal_code'],
]);

test('postal codes are stored the way the country writes them', function (string $country, string $typed, ?string $stored) {
    expect(PostalCode::normalize($country, $typed))->toBe($stored);
})->with([
    ['NL', '2018ab', '2018 AB'], ['BE', ' 2000 ', '2000'], ['BE', '200', null], ['FR', '75001', '75001'],
    ['DE', '1234', null], ['IE', 'd02x285', 'D02 X285'],
]);

test('every delivery country has an example its own rule accepts', function (string $country) {
    expect(PostalCode::normalize($country, (string) PostalCode::example($country)))->toBe(PostalCode::example($country));
})->with(fn () => ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE']);

test('a member gets the address of their own last paid order, never of somebody else', function () {
    $user = User::factory()->create();
    $address = ['shipping_line1' => 'Meir 1', 'shipping_city' => 'Antwerpen', 'shipping_postal_code' => '2000', 'shipping_country' => 'BE'];

    // Same email, other account.
    Order::factory()->forUser(User::factory()->create())->paid()->create([...$address, 'email' => $user->email]);
    expect(ShippingAddress::lastUsedBy($user))->toBeNull()
        ->and(ShippingAddress::lastUsedBy(null))->toBeNull();

    Order::factory()->forUser($user)->paid()->create($address);
    Order::factory()->forUser($user)->create([...$address, 'shipping_line1' => 'Unpaid 9', 'status' => OrderStatus::Incomplete]);

    expect(ShippingAddress::lastUsedBy($user))->shipping_line1->toBe('Meir 1');
});
