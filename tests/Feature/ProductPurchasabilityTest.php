<?php

use App\Enums\EditionPieceStatus;
use App\Enums\ProductStatus;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Product;

function firstAvailableFoundingPiece(): EditionPiece
{
    return EditionPiece::query()
        ->where('product_id', Product::founding()->id)
        ->where('status', EditionPieceStatus::Available)
        ->orderBy('edition_number')
        ->firstOrFail();
}

test('checkout rejects a published product that is not on sale', function (ProductStatus $status) {
    actingAsCheckoutUser();
    $product = Product::factory()->create(['status' => $status, 'stock_quantity' => 3]);

    $this->post(localized('maison.checkout.store'), checkoutPayload([
        'product_id' => $product->id,
        'edition_piece_id' => null,
    ]))->assertSessionHasErrors([
        'product_id' => __('This product is not available for checkout yet.'),
    ]);

    expect(Order::query()->count())->toBe(0)
        ->and($product->fresh()->stock_quantity)->toBe(3);
})->with([
    'coming soon' => ProductStatus::ComingSoon,
    'archived' => ProductStatus::Archived,
]);

test('checkout without a product id rejects a founding product that is coming soon', function () {
    actingAsCheckoutUser();
    Product::founding()->update(['status' => ProductStatus::ComingSoon]);

    $this->post(localized('maison.checkout.store'), checkoutPayload())
        ->assertSessionHasErrors('product_id');

    expect(Order::query()->count())->toBe(0);
});

test('an edition number cannot be held while the product is not purchasable', function (array $attributes) {
    actingAsCheckoutUser();
    $product = Product::founding();
    $product->update($attributes);
    $piece = firstAvailableFoundingPiece();

    $this->postJson(localized('maison.products.editions.hold', [
        'product' => $product->slug,
        'editionPiece' => $piece->id,
    ]))->assertJsonValidationErrors('checkout');

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available);
})->with([
    'coming soon' => [['status' => ProductStatus::ComingSoon]],
    'archived' => [['status' => ProductStatus::Archived]],
    'early access, not a member' => [['public_at' => '2999-01-01 00:00:00']],
]);

test('the shared checkout context says whether the founding product is on sale', function (ProductStatus $status, bool $purchasable) {
    Product::founding()->update(['status' => $status]);

    $this->get(localized('maison.home'))
        ->assertInertia(fn ($page) => $page->where('checkout.purchasable', $purchasable));
})->with([
    'active' => [ProductStatus::Active, true],
    'coming soon' => [ProductStatus::ComingSoon, false],
]);
