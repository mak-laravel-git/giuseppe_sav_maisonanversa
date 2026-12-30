<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\RoleEnum;
use App\Mail\Orders\OrderStatusUpdated;
use App\Mail\Returns\AdminReturnRequestMail;
use App\Mail\Returns\ReturnDecisionMail;
use App\Mail\Returns\ReturnRefundIssuedMail;
use App\Mail\Returns\ReturnRequestReceivedMail;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Returns\ReturnService;
use App\Support\OrderPresenter;
use App\Support\RefundSummary;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\IdempotencyException;
use Stripe\Service\RefundService;
use Stripe\StripeClient;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    config(['cashier.secret' => 'sk_test_fake']);
    Queue::fake();

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::ADMIN->value);
    $this->customer = User::factory()->create();
});

/** Stripe that records every refund it is asked for. */
function stripeRefundLog(): ArrayObject
{
    $log = new ArrayObject;
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')->andReturnUsing(function (array $payload, array $options = []) use ($log): object {
        $log->append([...$payload, 'key' => $options['idempotency_key'] ?? null]);

        return (object) ['id' => 're_'.count($log)];
    });
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);

    return $log;
}

/** A return of one € 499 product that arrived back at the house. */
function returnedOrder(User $customer, User $admin, string $locale = 'nl'): OrderReturn
{
    $order = Order::factory()->forUser($customer)->create([
        'product_id' => Product::factory()->create(['amount' => '499.00'])->id,
        'edition_number' => 99,
        'amount' => '499.00',
        'locale' => $locale,
        'status' => OrderStatus::Delivered,
        'stripe_payment_intent_id' => 'pi_deduction',
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);
    Payment::factory()->create([
        'order_id' => $order->id,
        'status' => PaymentStatus::Paid,
        'amount' => '499.00',
        'stripe_payment_intent_id' => 'pi_deduction',
    ]);

    $service = app(ReturnService::class);
    $return = $service->request($order->fresh(), $customer, ReturnReason::Other, 'Too heavy for me', true);
    $service->approve($return->fresh(), $admin);
    $service->addTracking($return->fresh(), $customer, 'bpost', '323210742359953080205037');

    return $service->markReceived($return->fresh(), $admin);
}

/** The non-breaking space after the euro sign, as a plain one. */
function plainSpaces(string $text): string
{
    return str_replace("\u{00A0}", ' ', $text);
}

test('a lowered refund needs a reason, and nothing is refunded without one', function () {
    $log = stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);

    $this->actingAs($this->admin)
        ->post(route('admin.returns.refund', ['locale' => 'nl', 'orderReturn' => $return->id]), ['refund_amount' => '450.00'])
        ->assertSessionHasErrors('deduction_reason');

    expect($log)->toHaveCount(0)
        ->and($return->fresh()->status)->toBe(ReturnStatus::Received)
        ->and($return->fresh()->expected_refund_amount)->toBe('499.00');
});

test('a lowered refund shows paid, deduction and refunded everywhere', function () {
    $log = stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);

    $this->actingAs($this->admin)
        ->post(route('admin.returns.refund', ['locale' => 'nl', 'orderReturn' => $return->id]), [
            'refund_amount' => '450.00',
            'deduction_reason' => 'Krassen op het frame',
        ])
        ->assertSessionHasNoErrors();

    $order = $return->order->fresh();
    app()->setLocale('nl');
    $label = 'Gedeeltelijk terugbetaald – € 450,00 van € 499,00';
    $detail = app(OrderPresenter::class)->detail($order);

    expect($log[0]['amount'])->toBe(45000)
        ->and($order->status)->toBe(OrderStatus::Refunded)
        ->and($order->latestPayment->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($order->latestPayment->refunded_amount)->toBe('450.00')
        ->and(plainSpaces($detail['status']))->toBe($label)
        ->and(plainSpaces($detail['payment']['status']))->toBe($label)
        ->and(plainSpaces($detail['payment']['refunded']))->toBe('€ 450,00')
        ->and(plainSpaces($detail['items'][0]['returns'][0]['status']))->toBe($label);

    $mail = plainSpaces((new ReturnRefundIssuedMail($return->fresh()))->render());
    expect($mail)->toContain('€ 499,00')->toContain('− € 49,00')->toContain('€ 450,00')->toContain('Krassen op het frame');

    $this->get(route('admin.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertInertia(fn ($page) => $page
            ->where('return.status_label', fn (string $status): bool => plainSpaces($status) === $label)
            ->where('return.refund.reason', 'Krassen op het frame')
            ->where('return.events', fn ($events): bool => collect($events)->contains(
                fn (array $event): bool => plainSpaces($event['to']) === $label && $event['note'] === 'Krassen op het frame',
            )));

    $this->get(route('admin.orders.index', ['locale' => 'nl']))
        ->assertInertia(fn ($page) => $page->where('orders.data.0.status', fn (string $status): bool => plainSpaces($status) === $label));

    $this->actingAs($this->customer)
        ->get(route('member.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertInertia(fn ($page) => $page
            ->where('return.refund.kind', 'deduction')
            ->where('return.refund.deduction', fn (string $amount): bool => plainSpaces($amount) === '€ 49,00'));
});

test('a full refund stays a plain refund without a deduction', function () {
    stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);

    app(ReturnService::class)->refundFull($return, $this->admin, '499.00', 'left over text');

    $order = $return->order->fresh();
    expect($return->fresh()->deduction_reason)->toBeNull()
        ->and($order->latestPayment->status)->toBe(PaymentStatus::Refunded)
        ->and(RefundSummary::forReturn($return->fresh())['kind'])->toBe('full')
        ->and(RefundSummary::orderLabel($order))->toBeNull();
});

test('a return completed before the amounts were recorded still shows what went back', function () {
    stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);
    app(ReturnService::class)->refundFull($return, $this->admin, '450.00', 'x');
    $return->fresh()->update(['deduction_reason' => null]);
    $return->order->latestPayment()->first()->update(['refunded_amount' => null, 'status' => PaymentStatus::Refunded]);

    app()->setLocale('en');
    $refund = RefundSummary::forReturn($return->fresh());

    expect(RefundSummary::orderLabel($return->order->fresh()))->toBe('Partially refunded – €450.00 of €499.00')
        ->and($refund)->deduction->toBe('€49.00')->reason->toBeNull();
});

test('an order refunded in full before the amounts were recorded shows as refunded', function () {
    stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);
    app(ReturnService::class)->refundPartial($return, $this->admin, '50.00', 'Goodwill');
    app(OrderFulfillment::class)->markRefunded($return->order->fresh());
    $return->order->latestPayment()->first()->update(['refunded_amount' => null]);

    expect(RefundSummary::refundedCents($return->order->fresh()))->toBe(49900);
});

test('a goodwill refund is not called a deduction, and a later full refund pays only the rest', function () {
    $log = stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin, 'en');
    app(ReturnService::class)->refundPartial($return, $this->admin, '50.00', 'A small scratch');

    app()->setLocale('en');
    $order = $return->order->fresh();
    $refund = RefundSummary::forReturn($return->fresh());

    expect($refund)->kind->toBe('goodwill')->deduction->toBeNull()->refunded->toBe('€50.00')
        ->and($order->status)->toBe(OrderStatus::Delivered)
        ->and(app(OrderPresenter::class)->summary($order)['status'])->toBe('Partially refunded – €50.00 of €499.00')
        ->and((new ReturnDecisionMail($return->fresh()))->render())->toContain('€50.00 of €499.00');

    $this->actingAs($this->admin)
        ->patch(route('admin.orders.update', ['locale' => 'nl', 'order' => $order->id]), ['status' => 'refunded', 'message' => 'The rest.'])
        ->assertSessionHasNoErrors();

    app()->setLocale('en');
    $order = $order->fresh();
    $event = $order->statusEvents()->reorder()->latest('id')->first();

    expect($log[1]['amount'])->toBe(44900)
        ->and($order->latestPayment->refunded_amount)->toBe('499.00')
        ->and(app(OrderPresenter::class)->summary($order)['status'])->toBe('Refunded')
        ->and((new OrderStatusUpdated($order, $event))->render())->toContain('€449.00');
});

test('an order that is already refunded cannot be refunded again from its page', function () {
    $log = stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);
    app(ReturnService::class)->refundFull($return, $this->admin, '450.00', 'Used');

    $this->actingAs($this->admin)
        ->patch(route('admin.orders.update', ['locale' => 'nl', 'order' => $return->order_id]), ['status' => 'refunded', 'message' => 'Again'])
        ->assertSessionHasErrors('status');

    expect($log)->toHaveCount(1);
});

test('completing a return twice refunds once', function () {
    $log = stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);
    $stale = $return->fresh();
    app(ReturnService::class)->refundFull($return, $this->admin);

    expect(fn () => app(ReturnService::class)->refundFull($stale, $this->admin))->toThrow(ValidationException::class)
        ->and($log)->toHaveCount(1);
});

test('no more can go back than what is left on the order', function () {
    stripeRefundLog();
    $return = returnedOrder($this->customer, $this->admin);
    $return->order->latestPayment->update(['refunded_amount' => '100.00', 'status' => PaymentStatus::PartiallyRefunded]);

    expect(fn () => app(ReturnService::class)->refundFull($return->fresh(), $this->admin, '450.00', 'x'))
        ->toThrow(ValidationException::class);

    app(ReturnService::class)->refundFull($return->fresh(), $this->admin);

    expect($return->fresh())->refund_amount->toBe('399.00')->deduction_reason->toBe(RefundSummary::ALREADY_REFUNDED)
        ->and($return->order->fresh()->latestPayment->refunded_amount)->toBe('499.00');
});

test('a new attempt with another amount takes over a refund Stripe already made', function (bool $earlierExists, array $expected) {
    $return = returnedOrder($this->customer, $this->admin);
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')
        ->withArgs(fn (array $payload, array $options): bool => $options['idempotency_key'] === 'return-full-'.$return->id)
        ->andThrow(new IdempotencyException('Keys for idempotent requests can only be used with the same parameters.'));
    $refunds->shouldReceive('all')->andReturn((object) ['data' => $earlierExists ? [
        (object) ['id' => 're_first', 'amount' => 45000, 'status' => 'succeeded', 'metadata' => ['order_return_id' => (string) $return->id]],
    ] : []]);
    $refunds->shouldReceive('create')
        ->times($earlierExists ? 0 : 1)
        ->withArgs(fn (array $payload, array $options): bool => $options['idempotency_key'] === 'return-full-'.$return->id.'-40000')
        ->andReturn((object) ['id' => 're_second']);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);

    app(ReturnService::class)->refundFull($return, $this->admin, '400.00', 'Used');

    expect([$return->fresh()->stripe_refund_id, $return->fresh()->refund_amount])->toBe($expected);
})->with([
    'the first one went through' => [true, ['re_first', '450.00']],
    'the first one failed' => [false, ['re_second', '400.00']],
]);

test('the reason of a return is required and reaches the team with the item and its number', function () {
    $return = returnedOrder($this->customer, $this->admin);
    $order = $return->order;
    $return->events()->delete();
    $return->items()->delete();
    $return->delete();

    $payload = ['confirmed' => '1', 'comment' => 'Te zwaar'];
    $url = route('member.orders.returns.store', ['locale' => 'nl', 'order' => $order->id]);

    $this->actingAs($this->customer)->post($url, $payload)->assertSessionHasErrors('reason');
    $this->post($url, [...$payload, 'reason' => 'prefer_not_to_say'])->assertSessionHasNoErrors();

    $new = OrderReturn::query()->sole();
    expect($new->reason)->toBe(ReturnReason::PreferNotToSay)
        ->and((new AdminReturnRequestMail($new))->render())->toContain('Te zwaar')->toContain('Zeg ik liever niet');
});

test('return mails list the item left aligned', function () {
    $return = returnedOrder($this->customer, $this->admin);

    expect((new ReturnRequestReceivedMail($return))->render())
        ->toContain($return->items->first()->orderItem->displayName())
        ->not->toContain('<ul');
});
