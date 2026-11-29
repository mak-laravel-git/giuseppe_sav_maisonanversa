<?php

use App\Console\Commands\FoundingCircle\PromoteRegisterInscriptionsCommand;
use App\Enums\OrderStatus;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Edition\EditionAllocator;
use App\Services\FoundingCircle\FoundingCircleRegisterSnapshot;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Services\Returns\ReturnService;
use App\Support\FoundingCircleRegisterPresenter;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Events\WebhookReceived;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    Queue::fake();
    Mail::fake();
});

function heritagePiece(int $number): EditionPiece
{
    $product = Product::founding();

    return EditionPiece::query()
        ->where('product_id', $product->id)
        ->where('edition_number', $product->formatEditionLabel($number))
        ->firstOrFail();
}

function payForHeritageNumber(User $user, int $number, ?string $paymentIntent = null): Order
{
    $order = Order::factory()->forUser($user)->create([
        'status' => OrderStatus::Incomplete,
        'product_id' => Product::founding()->id,
        'edition_piece_id' => heritagePiece($number)->id,
    ]);

    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => "cs_test_counter_{$order->id}",
        'payment_status' => 'paid',
        'payment_intent' => $paymentIntent,
        'metadata' => ['order_id' => (string) $order->id],
    ]);

    return $order->fresh();
}

/**
 * The counter must read as expected, and the register rows still free must be
 * exactly the places the counter calls remaining.
 */
function expectPlacesTaken(int $taken, int $remaining): void
{
    expect(app(FoundingCircleRegisterSnapshot::class)->share())
        ->toMatchArray([
            'taken_count' => $taken,
            'remaining_count' => $remaining,
            'places_total' => 100,
        ])
        ->and(collect(app(FoundingCircleRegisterPresenter::class)->ledger())->where('state', 'available'))
        ->toHaveCount($remaining);
}

/**
 * @return array<string, mixed>
 */
function registerPlace(int $number): array
{
    return collect(app(FoundingCircleRegisterPresenter::class)->ledger())
        ->firstWhere('sequence', $number);
}

test('only the archive number is taken before any sale', function () {
    expectPlacesTaken(1, 99);
    expect(registerPlace(1)['state'])->toBe('archive');
});

test('the homepage, register and product page all send the same live count', function (string $route, array $parameters) {
    payForHeritageNumber(User::factory()->create(), 12);

    $this->get(localized($route, $parameters))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('foundingRegister.taken_count', 2)
            ->where('foundingRegister.remaining_count', 98)
            ->where('foundingRegister.places_total', 100)
        );
})->with([
    'homepage and opening' => ['maison.home', []],
    'register page' => ['maison.register', []],
    'product page' => ['maison.products.show', ['product' => Product::FOUNDING_SLUG]],
]);

test('the stripe webhooks take a place on payment and free it on a full refund', function () {
    $order = Order::factory()->forUser(User::factory()->create())->create([
        'status' => OrderStatus::Incomplete,
        'product_id' => Product::founding()->id,
        'edition_piece_id' => heritagePiece(12)->id,
    ]);

    event(new WebhookReceived([
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_counter_webhook',
            'payment_status' => 'paid',
            'payment_intent' => 'pi_counter_webhook',
            'metadata' => ['order_id' => (string) $order->id],
        ]],
    ]));

    expectPlacesTaken(2, 98);
    expect(registerPlace(12)['state'])->toBe('reserved');

    event(new WebhookReceived([
        'type' => 'charge.refunded',
        'data' => ['object' => [
            'id' => 'ch_counter_webhook',
            'payment_intent' => 'pi_counter_webhook',
            'refunded' => true,
        ]],
    ]));

    expectPlacesTaken(1, 99);
    expect(registerPlace(12)['state'])->toBe('available');
});

test('a reserved place becomes inscribed fourteen days after delivery and not sooner', function (int $daysAgo, string $state) {
    $order = payForHeritageNumber(User::factory()->create(), 12);
    $order->update(['delivered_on' => now()->subDays($daysAgo)->toDateString()]);

    $this->artisan(PromoteRegisterInscriptionsCommand::class)->assertSuccessful();

    expect(registerPlace(12)['state'])->toBe($state);
    expectPlacesTaken(2, 98);
})->with([
    'thirteen days' => [13, 'reserved'],
    'fourteen days' => [14, 'inscribed'],
]);

test('an unpaid checkout hold takes no place', function () {
    app(EditionAllocator::class)->holdForUser(
        User::factory()->create(),
        Product::founding(),
        heritagePiece(12)->id,
    );

    expectPlacesTaken(1, 99);
    expect(registerPlace(12)['state'])->toBe('available');
});

test('cancelling before shipping frees the place', function () {
    $user = User::factory()->create();
    $order = payForHeritageNumber($user, 12);

    app(ReturnService::class)->cancelOrderBeforeShipping($order, $user);

    expectPlacesTaken(1, 99);
    expect(registerPlace(12)['state'])->toBe('available');
});

test('a return in progress keeps the place taken', function () {
    $order = payForHeritageNumber(User::factory()->create(), 12);

    app(FoundingCircleRegistrar::class)->markReturningForOrder($order);

    expect(registerPlace(12)['state'])->toBe('returning');
    expectPlacesTaken(2, 98);
});

test('a sold racket without a register row still takes its number and shows reserved', function () {
    $user = User::factory()->create();

    payForHeritageNumber($user, 12);
    payForHeritageNumber($user, 13);

    expectPlacesTaken(3, 97);
    expect(registerPlace(12))->toMatchArray([
        'state' => 'reserved',
        'label_key' => 'Reserved',
        'name' => null,
    ]);
});

test('an admin assignment takes a place and removing the member frees it', function () {
    $member = User::factory()->create();
    $registrar = app(FoundingCircleRegistrar::class);

    $registrar->assign($member, 8);

    expectPlacesTaken(2, 98);

    $registrar->releaseMember($member);

    expectPlacesTaken(1, 99);
});
