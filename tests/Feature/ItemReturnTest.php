<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\RoleEnum;
use App\Models\EditionPiece;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Edition\LimitedEditionLedger;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Services\Returns\ReturnEligibility;
use App\Services\Returns\ReturnService;
use App\Support\OrderPresenter;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Stripe\Service\RefundService;
use Stripe\StripeClient;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    config(['cashier.secret' => 'sk_test_fake']);
    Queue::fake();
});

/**
 * @return array{calls: ArrayObject<int, array<string, mixed>>}
 */
function recordStripeRefunds(): array
{
    $calls = new ArrayObject;
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')->andReturnUsing(function (array $payload) use ($calls): object {
        $calls->append($payload);

        return (object) ['id' => 're_item_'.count($calls)];
    });

    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);

    return ['calls' => $calls];
}

/**
 * A delivered order of three lines: the founding racket Nº 012 (249), a second limited
 * edition Nº 003 (120) and two accessories (40 each).
 *
 * @return array{user: User, order: Order, racket: OrderItem, second: OrderItem, accessory: OrderItem, accessoryProduct: Product, secondProduct: Product}
 */
function deliveredGroupOrder(): array
{
    $user = User::factory()->create();
    $founding = Product::founding();
    $racketPiece = EditionPiece::query()
        ->where('product_id', $founding->id)
        ->where('edition_number', $founding->formatEditionLabel(12))
        ->firstOrFail();

    $secondProduct = Product::factory()->limitedEdition(6)->create(['amount' => '120.00']);
    app(LimitedEditionLedger::class)->sync($secondProduct);
    $secondPiece = EditionPiece::query()
        ->where('product_id', $secondProduct->id)
        ->where('edition_number', $secondProduct->formatEditionLabel(3))
        ->firstOrFail();

    $accessoryProduct = Product::factory()->create(['stock_quantity' => 3, 'amount' => '40.00']);

    $order = Order::factory()->forUser($user)->paid()->create([
        'product_id' => $founding->id,
        'edition_piece_id' => $racketPiece->id,
        'edition_number' => 12,
        'amount' => '449.00',
        'stripe_payment_intent_id' => 'pi_group_order',
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(5),
        'delivered_at' => now()->subDays(2),
        'delivered_on' => now()->subDays(2)->toDateString(),
    ]);

    $racket = $order->items()->sole();
    $racket->update(['unit_amount' => '249.00']);
    $second = $order->items()->create([
        'product_id' => $secondProduct->id,
        'edition_piece_id' => $secondPiece->id,
        'edition_number' => 3,
        'quantity' => 1,
        'unit_amount' => '120.00',
    ]);
    $accessory = $order->items()->create([
        'product_id' => $accessoryProduct->id,
        'quantity' => 2,
        'unit_amount' => '40.00',
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'status' => PaymentStatus::Paid,
        'stripe_payment_intent_id' => 'pi_group_order',
        'amount' => '449.00',
    ]);

    foreach ([$racketPiece, $secondPiece] as $piece) {
        $piece->fill([
            'status' => EditionPieceStatus::Allocated,
            'order_id' => $order->id,
            'allocated_at' => now(),
        ])->save();
    }

    app(FoundingCircleRegistrar::class)->inscribeFromOrder($order);

    return [
        'user' => $user,
        'order' => $order->fresh(),
        'racket' => $racket->fresh(),
        'second' => $second->fresh(),
        'accessory' => $accessory->fresh(),
        'accessoryProduct' => $accessoryProduct,
        'secondProduct' => $secondProduct,
    ];
}

function refundReturn(OrderReturn $return): OrderReturn
{
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);
    $service = app(ReturnService::class);

    $service->approve($return->fresh(), $admin);
    $service->addTracking($return->fresh(), $return->user, 'Bpost', 'TRACK-ITEM');
    $service->markReceived($return->fresh(), $admin);

    return $service->refundFull($return->fresh(), $admin);
}

test('a customer returns one line of a group order and the rest stays theirs', function () {
    ['user' => $user, 'order' => $order, 'accessory' => $accessory] = deliveredGroupOrder();

    $return = app(ReturnService::class)->request($order, $user, null, null, true, [], [$accessory->id => 1]);

    expect($return->items)->toHaveCount(1)
        ->and($return->items->first())->order_item_id->toBe($accessory->id)->quantity->toBe(1)->unit_amount->toBe('40.00')
        ->and($return->expected_refund_amount)->toBe('40.00')
        ->and($return->includesFoundingRacket())->toBeFalse()
        ->and(EditionPiece::query()->find($order->edition_piece_id)->status)->toBe(EditionPieceStatus::Allocated)
        ->and(app(ReturnEligibility::class)->returnableQuantities($order)[$accessory->id])->toBe(1);
});

test('asking for no items returns everything still open for the order amount', function () {
    ['user' => $user, 'order' => $order] = deliveredGroupOrder();

    $return = app(ReturnService::class)->request($order, $user, null, null, true);

    expect($return->items)->toHaveCount(3)
        ->and($return->expected_refund_amount)->toBe('449.00')
        ->and($return->includesFoundingRacket())->toBeTrue();
});

test('a return cannot ask for more than was bought or for nothing', function (callable $items) {
    ['user' => $user, 'order' => $order, 'accessory' => $accessory] = deliveredGroupOrder();

    expect(fn () => app(ReturnService::class)->request($order, $user, null, null, true, [], $items($accessory)))
        ->toThrow(ValidationException::class);
})->with([
    'too many' => [fn (OrderItem $accessory): array => [$accessory->id => 3]],
    'nothing chosen' => [fn (OrderItem $accessory): array => [$accessory->id => 0]],
    'another order\'s line' => [fn (OrderItem $accessory): array => [999999 => 1]],
]);

test('a refunded accessory goes back to stock and only its money is refunded', function () {
    $stripe = recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'accessory' => $accessory, 'accessoryProduct' => $product] = deliveredGroupOrder();

    $return = app(ReturnService::class)->request($order, $user, null, null, true, [], [$accessory->id => 1]);
    $return = refundReturn($return);

    expect($return->status)->toBe(ReturnStatus::Refunded)
        ->and($stripe['calls']->getArrayCopy())->toHaveCount(1)
        ->and($stripe['calls'][0])->amount->toBe(4000)
        ->and($product->fresh()->stock_quantity)->toBe(4)
        ->and($accessory->fresh()->released_quantity)->toBe(1)
        ->and($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($order->latestPayment()->first()->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and(EditionPiece::query()->find($order->edition_piece_id)->status)->toBe(EditionPieceStatus::Allocated)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeTrue();
});

test('a refunded second edition frees its number and leaves the racket alone', function () {
    recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'second' => $second, 'secondProduct' => $product] = deliveredGroupOrder();
    $pieceId = $second->edition_piece_id;

    $return = app(ReturnService::class)->request($order, $user, null, null, true, [], [$second->id => 1]);
    refundReturn($return);

    expect(EditionPiece::query()->find($pieceId))->status->toBe(EditionPieceStatus::Available)->order_id->toBeNull()
        ->and($second->fresh())->edition_piece_id->toBeNull()->edition_number->toBeNull()
        ->and(EditionPiece::query()->find($order->edition_piece_id)->status)->toBe(EditionPieceStatus::Allocated)
        ->and($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($return->items()->first()->edition_piece_id)->toBe($pieceId);
});

test('returning the racket marks its number returning and frees it after the refund', function () {
    recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'racket' => $racket, 'second' => $second] = deliveredGroupOrder();
    $racketPieceId = $order->edition_piece_id;

    $return = app(ReturnService::class)->request($order, $user, null, null, true, [], [$racket->id => 1]);

    expect(EditionPiece::query()->find($racketPieceId)->status)->toBe(EditionPieceStatus::Returning);

    refundReturn($return);

    expect(EditionPiece::query()->find($racketPieceId)->status)->toBe(EditionPieceStatus::Available)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(EditionPiece::query()->find($second->edition_piece_id)->status)->toBe(EditionPieceStatus::Allocated)
        ->and($order->fresh()->status)->toBe(OrderStatus::Delivered);
});

test('the order is refunded once every line has come back', function () {
    $stripe = recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'racket' => $racket, 'second' => $second, 'accessory' => $accessory, 'accessoryProduct' => $product] = deliveredGroupOrder();
    $service = app(ReturnService::class);
    $racketPieceId = $racket->edition_piece_id;
    $secondPieceId = $second->edition_piece_id;

    refundReturn($service->request($order, $user, null, null, true, [], [$accessory->id => 2]));
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)
        ->and($product->fresh()->stock_quantity)->toBe(5);

    refundReturn($service->request($order->fresh(), $user, null, null, true, [], [$second->id => 1]));
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered);

    refundReturn($service->request($order->fresh(), $user, null, null, true));

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and($order->latestPayment()->first()->status)->toBe(PaymentStatus::Refunded)
        ->and(collect($stripe['calls']->getArrayCopy())->pluck('amount')->all())->toBe([8000, 12000, 24900])
        ->and($order->items()->get()->every(fn (OrderItem $item): bool => $item->released_quantity >= $item->quantity))->toBeTrue()
        ->and(EditionPiece::query()->find($racketPieceId)->status)->toBe(EditionPieceStatus::Available)
        ->and(EditionPiece::query()->find($secondPieceId)->status)->toBe(EditionPieceStatus::Available);
});

test('a declined or cancelled return gives its lines back to be returned again', function () {
    ['user' => $user, 'order' => $order, 'accessory' => $accessory] = deliveredGroupOrder();
    $service = app(ReturnService::class);

    $return = $service->request($order, $user, null, null, true, [], [$accessory->id => 2]);
    expect(app(ReturnEligibility::class)->returnableQuantities($order)[$accessory->id])->toBe(0);

    $service->cancel($return, $user);

    expect(app(ReturnEligibility::class)->returnableQuantities($order)[$accessory->id])->toBe(2);
});

test('the order page lists each line with its price and the history of its returns', function () {
    recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'accessory' => $accessory] = deliveredGroupOrder();
    $return = app(ReturnService::class)->request($order, $user, null, null, true, [], [$accessory->id => 1]);
    refundReturn($return);

    $detail = app(OrderPresenter::class)->detail($order->fresh());
    $line = collect($detail['items'])->firstWhere('id', $accessory->id);

    expect($detail['items'])->toHaveCount(3)
        ->and($line)->qty->toBe(2)->price->not->toBeEmpty()->returnable_quantity->toBe(1)
        ->and($line['returns'])->toHaveCount(1)
        ->and($line['returns'][0])->number->toBe($return->number)->quantity->toBe(1)->back_in_stock->toBeTrue()->status_key->toBe('refunded')
        ->and($detail['label'])->toContain('+ 2');
});

test('a member chooses the lines to return from the order form', function () {
    ['user' => $user, 'order' => $order, 'accessory' => $accessory, 'second' => $second] = deliveredGroupOrder();

    $this->actingAs($user)
        ->post(route('member.orders.returns.store', ['locale' => 'nl', 'order' => $order->id]), [
            'confirmed' => '1',
            'reason' => ReturnReason::NotExpected->value,
            'items' => [$accessory->id => 1, $second->id => 1],
        ])
        ->assertRedirect();

    $return = OrderReturn::query()->sole();

    expect($return->items->pluck('order_item_id')->sort()->values()->all())->toBe(collect([$accessory->id, $second->id])->sort()->values()->all())
        ->and($return->expected_refund_amount)->toBe('160.00');

    $this->actingAs($user)
        ->get(route('member.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertInertia(fn ($page) => $page->has('return.lines', 2));
});

test('a stripe full refund after a partial item return gives back only what is left', function () {
    recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'accessory' => $accessory, 'accessoryProduct' => $product] = deliveredGroupOrder();
    refundReturn(app(ReturnService::class)->request($order, $user, null, null, true, [], [$accessory->id => 2]));

    app(OrderFulfillment::class)->markRefunded($order->fresh());

    expect($product->fresh()->stock_quantity)->toBe(5)
        ->and($order->fresh()->status)->toBe(OrderStatus::Refunded);
});

test('refunding the rest of an order after item returns asks stripe for only what is left', function () {
    $stripe = recordStripeRefunds();
    ['user' => $user, 'order' => $order, 'accessory' => $accessory] = deliveredGroupOrder();
    refundReturn(app(ReturnService::class)->request($order, $user, null, null, true, [], [$accessory->id => 2]));

    app(OrderFulfillment::class)->refund($order->fresh());

    expect(collect($stripe['calls']->getArrayCopy())->pluck('amount')->all())->toBe([8000, 36900]);
});
