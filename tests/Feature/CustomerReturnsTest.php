<?php

use App\Enums\EditionPieceStatus;
use App\Enums\NotificationEmailType;
use App\Enums\NotificationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnReason;
use App\Enums\ReturnStatus;
use App\Enums\RoleEnum;
use App\Jobs\Orders\SendOrderCancelledAdminMail;
use App\Jobs\Orders\SendOrderCancelledBuyerMail;
use App\Jobs\Returns\SendReturnAdminRequestMail;
use App\Jobs\Returns\SendReturnAdminUpdateMail;
use App\Jobs\Returns\SendReturnCustomerMail;
use App\Mail\OrderConfirmation;
use App\Mail\Orders\AdminOrderCancelled;
use App\Mail\Orders\OrderCancelled;
use App\Mail\Orders\OrderStatusUpdated;
use App\Mail\Returns\AdminReturnUpdateMail;
use App\Mail\Returns\ReturnApprovedMail;
use App\Mail\Returns\ReturnCancelledMail;
use App\Mail\ShippingNotification;
use App\Models\AppNotification;
use App\Models\EditionPiece;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderStatusEvent;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AdminMail\NotificationRecipients;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Services\Returns\GuestReturnLink;
use App\Services\Returns\ReturnEligibility;
use App\Services\Returns\ReturnService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Stripe\Exception\InvalidRequestException;
use Stripe\Service\RefundService;
use Stripe\StripeClient;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    config(['cashier.secret' => 'sk_test_fake']);
});

function fakeStripeRefund(?string $id = 're_test_123'): void
{
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')
        ->andReturn((object) ['id' => $id]);

    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);
}

function heritagePaidOrder(User $user, int $edition = 12): Order
{
    $product = Product::founding();
    $piece = EditionPiece::query()
        ->where('product_id', $product->id)
        ->where('edition_number', $product->formatEditionLabel($edition))
        ->firstOrFail();

    $order = Order::factory()->forUser($user)->paid()->create([
        'product_id' => $product->id,
        'edition_piece_id' => $piece->id,
        'edition_number' => $edition,
        'amount' => '249.00',
        'stripe_payment_intent_id' => 'pi_test_return_'.$edition,
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'status' => PaymentStatus::Paid,
        'stripe_payment_intent_id' => $order->stripe_payment_intent_id,
        'amount' => $order->amount,
    ]);

    $piece->fill([
        'status' => EditionPieceStatus::Allocated,
        'order_id' => $order->id,
        'allocated_at' => now(),
    ])->save();

    app(FoundingCircleRegistrar::class)->inscribeFromOrder($order);

    return $order->fresh();
}

test('unshipped paid orders can be cancelled with a full refund and freed edition', function () {
    Queue::fake();
    fakeStripeRefund();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 15);

    $this->actingAs($user)
        ->post(route('member.orders.cancel', ['locale' => 'nl', 'order' => $order->id]))
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Available);
});

test('return items is visible within the withdrawal window and gone after day 15', function () {
    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 16);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(10),
        'delivered_at' => now()->subDays(3),
        'delivered_on' => now()->subDays(3)->toDateString(),
    ]);

    $eligibility = app(ReturnEligibility::class)->forOrder($order->fresh());

    expect($eligibility['can_return'])->toBeTrue()
        ->and($eligibility['request_deadline'])->toBe(now()->subDays(3)->addDays(14)->toDateString());

    $order->update([
        'delivered_on' => now()->subDays(15)->toDateString(),
        'delivered_at' => now()->subDays(15),
    ]);

    $ended = app(ReturnEligibility::class)->forOrder($order->fresh());

    expect($ended['can_return'])->toBeFalse()
        ->and($ended['period_ended'])->toBeTrue();
});

test('full racket return flow marks returning then available after refund', function () {
    Queue::fake();
    fakeStripeRefund('re_full_1');
    Storage::fake('public');

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 17);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(5),
        'delivered_at' => now()->subDays(2),
        'delivered_on' => now()->subDays(2)->toDateString(),
    ]);

    $this->actingAs($user)
        ->post(route('member.orders.returns.store', ['locale' => 'nl', 'order' => $order->id]), [
            'confirmed' => '1',
            'reason' => ReturnReason::NotExpected->value,
        ])
        ->assertRedirect();

    $return = OrderReturn::query()->where('order_id', $order->id)->first();

    expect($return)->not->toBeNull()
        ->and($return->status)->toBe(ReturnStatus::Requested)
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Returning);

    Queue::assertPushed(SendReturnCustomerMail::class);
    Queue::assertPushed(SendReturnAdminRequestMail::class);

    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);

    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'TRACK123');
    app(ReturnService::class)->markReceived($return->fresh(), $admin);
    app(ReturnService::class)->refundFull($return->fresh(), $admin);

    expect($return->fresh()->status)->toBe(ReturnStatus::Refunded)
        ->and($return->fresh()->stripe_refund_id)->toBe('re_full_1')
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Available)
        ->and(AppNotification::query()->where('type', NotificationType::Order)->where('title', 'Return refunded')->exists())->toBeTrue()
        ->and(UserNotification::query()->where('user_id', $user->id)->exists())->toBeTrue();

    app()->setLocale('en');

    expect(__('Return refunded'))->toBe('Return refunded');
});

test('partial refund stores amount and keeps the founding number', function () {
    Queue::fake();
    fakeStripeRefund('re_partial_1');

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 18);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(4),
        'delivered_at' => now()->subDays(2),
        'delivered_on' => now()->subDays(2)->toDateString(),
    ]);

    $return = app(ReturnService::class)->request(
        $order,
        $user,
        ReturnReason::Other,
        null,
        true,
    );

    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'DHL', 'DHL1');
    app(ReturnService::class)->refundPartial($return->fresh(), $admin, '200.00', 'Loss in value');

    $order->refresh()->load('latestPayment', 'editionPiece');

    expect($return->fresh()->status)->toBe(ReturnStatus::PartiallyRefunded)
        ->and((string) $return->fresh()->refund_amount)->toBe('200.00')
        ->and($return->fresh()->refund_reason)->toBe('Loss in value')
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeTrue()
        ->and($order->edition_number)->toBe(18)
        ->and($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->latestPayment?->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($order->editionPiece?->status)->toBe(EditionPieceStatus::Allocated);
});

test('declined return restores the inscribed edition', function () {
    Queue::fake();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 19);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(4),
        'delivered_at' => now()->subDays(1),
        'delivered_on' => now()->subDays(1)->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);
    expect(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Returning);

    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->decline($return->fresh(), $admin, 'Not received after 30 days');

    expect($return->fresh()->status)->toBe(ReturnStatus::Declined)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeTrue()
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Allocated);
});

test('customer can withdraw a requested return and restore the register', function () {
    Queue::fake();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 20);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);

    $this->actingAs($user)
        ->delete(route('member.returns.destroy', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertRedirect();

    expect($return->fresh()->status)->toBe(ReturnStatus::Cancelled)
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Allocated);
});

test('damaged reason requires photos and sets maison pays shipping', function () {
    Queue::fake();
    Storage::fake('public');

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 21);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $this->actingAs($user)
        ->post(route('member.orders.returns.store', ['locale' => 'nl', 'order' => $order->id]), [
            'confirmed' => '1',
            'reason' => ReturnReason::Damaged->value,
        ])
        ->assertSessionHasErrors('photos');

    $this->actingAs($user)
        ->post(route('member.orders.returns.store', ['locale' => 'nl', 'order' => $order->id]), [
            'confirmed' => '1',
            'reason' => ReturnReason::Damaged->value,
            'photos' => [UploadedFile::fake()->image('damage.jpg')],
        ])
        ->assertRedirect();

    $return = OrderReturn::query()->where('order_id', $order->id)->first();

    expect($return?->maison_pays_return_shipping)->toBeTrue()
        ->and($return?->photos)->toHaveCount(1);
});

test('a second return is blocked while a consuming return exists', function () {
    Queue::fake();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 22);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    app(ReturnService::class)->request($order, $user, null, null, true);

    expect(app(ReturnEligibility::class)->canRequestReturn($order->fresh()))->toBeFalse();
});

test('order confirmation mail includes the returns link', function () {
    $order = Order::factory()->paid()->create();

    $html = (new OrderConfirmation($order))->render();

    expect($html)->toContain(__('Changed your mind? You can return within 14 days via your account.'))
        ->and($html)->toContain(route('maison.returns', ['locale' => 'nl']));
});

test('public returns page and locale aliases resolve', function () {
    $this->get(route('maison.returns', ['locale' => 'en']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('maison/returns'));

    $this->get(route('maison.returns.retour', ['locale' => 'nl']))
        ->assertRedirect(route('maison.returns', ['locale' => 'nl']));

    $this->get(route('maison.returns.retours', ['locale' => 'fr']))
        ->assertRedirect(route('maison.returns', ['locale' => 'fr']));
});

test('admin returns index requires returns.manage', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);

    $this->actingAs($admin)
        ->get(route('admin.returns.index', ['locale' => 'nl']))
        ->assertOk();
});

test('shipping and delivered status mails include the returns CTA', function () {
    $order = Order::factory()->paid()->create([
        'edition_number' => 7,
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(2),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $shippingHtml = (new ShippingNotification($order))->render();
    expect($shippingHtml)
        ->toContain(__('Changed your mind? You can return within 14 days via your account.'))
        ->and($shippingHtml)->toContain(route('maison.returns', ['locale' => 'nl']));

    $event = OrderStatusEvent::factory()->forOrder($order)->create([
        'status' => OrderStatus::Delivered,
    ]);
    $statusHtml = (new OrderStatusUpdated($order, $event))->render();

    expect($statusHtml)
        ->toContain(__('Changed your mind? You can return within 14 days via your account.'))
        ->and($statusHtml)->toContain('Start een retour');
});

test('guest signed return link creates a return without an account', function () {
    $product = Product::founding();
    $order = Order::factory()->paid()->create([
        'user_id' => null,
        'product_id' => $product->id,
        'email' => 'guest-return@example.com',
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $url = app(GuestReturnLink::class)->createUrl($order, 'nl');
    expect($url)->not->toBeNull();

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('maison/guest-returns/create')
            ->where('order.id', (string) $order->id));

    $this->post(route('maison.guest-returns.store', ['locale' => 'nl', 'order' => $order->id]), [
        'confirmed' => '1',
        'reason' => ReturnReason::NotExpected->value,
    ])->assertRedirect();

    $return = OrderReturn::query()->where('order_id', $order->id)->first();

    expect($return)->not->toBeNull()
        ->and($return->user_id)->toBeNull()
        ->and($return->status)->toBe(ReturnStatus::Requested);

    $showUrl = app(GuestReturnLink::class)->showUrl($return, 'nl');

    $this->get($showUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('maison/guest-returns/show')
            ->where('return.number', $return->number));
});

test('admin partial refund rejects amounts above the expected maximum', function () {
    Queue::fake();
    fakeStripeRefund('re_partial_over');

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 42);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'TRACK-MAX');

    $this->actingAs($admin)
        ->post(route('admin.returns.partial-refund', ['locale' => 'nl', 'orderReturn' => $return->id]), [
            'refund_amount' => '9999.00',
            'refund_reason' => 'Too much',
        ])
        ->assertSessionHasErrors('refund_amount');

    expect($return->fresh()->status)->toBe(ReturnStatus::InTransit);
});

test('member return show hides ship instructions after refund', function () {
    Queue::fake();
    fakeStripeRefund('re_show_1');

    $address = "Maison Anversa\nMember Returns Desk\nAntwerpen";
    SiteSetting::current()->update([
        'return_address' => $address,
    ]);

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 43);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);
    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'TRACK-SHOW');
    app(ReturnService::class)->markReceived($return->fresh(), $admin);
    app(ReturnService::class)->refundFull($return->fresh(), $admin);

    $this->actingAs($user)
        ->get(route('member.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('member/returns/show')
            ->where('return.is_refunded', true)
            ->where('return.show_ship_instructions', false)
            ->where('return.refund.refunded', "€\u{00A0}249,00")
            ->where('return.refund.kind', 'full')
            ->where('return.return_address', $address));
});

test('admin cancel stores the dutch source note for translation', function () {
    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 41);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);

    $this->actingAs($admin)
        ->post(route('admin.returns.cancel', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertRedirect();

    expect($return->fresh()->status)->toBe(ReturnStatus::Cancelled)
        ->and($return->events()->reorder()->latest('id')->value('note'))->toBe('Cancelled by administrator.');
});

test('site setting withdrawal days shortens the return window', function () {
    SiteSetting::current()->update(['withdrawal_days' => 7]);

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 44);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(12),
        'delivered_at' => now()->subDays(10),
        'delivered_on' => now()->subDays(10)->toDateString(),
    ]);

    $eligibility = app(ReturnEligibility::class)->forOrder($order->fresh());

    expect($eligibility['can_return'])->toBeFalse()
        ->and($eligibility['period_ended'])->toBeTrue()
        ->and($eligibility['request_deadline'])->toBe(now()->subDays(10)->addDays(7)->toDateString());
});

test('tracking is blocked until the return is approved', function () {
    Queue::fake();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 45);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);

    expect(fn () => app(ReturnService::class)->addTracking($return, $user, 'Bpost', 'TOO-SOON'))
        ->toThrow(ValidationException::class);

    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'OK-TRACK');

    expect($return->fresh()->status)->toBe(ReturnStatus::InTransit)
        ->and($return->fresh()->tracking_number)->toBe('OK-TRACK');

    Queue::assertPushed(SendReturnCustomerMail::class, fn (SendReturnCustomerMail $job): bool => $job->template === 'approved');
});

test('complete refund can override the amount and still restock', function () {
    Queue::fake();
    fakeStripeRefund('re_override_1');

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 46);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    $return = app(ReturnService::class)->request($order, $user, null, null, true);
    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'OVERRIDE');
    app(ReturnService::class)->markReceived($return->fresh(), $admin);
    app(ReturnService::class)->refundFull($return->fresh(), $admin, '200.00', 'Scratches on the frame');

    expect($return->fresh()->status)->toBe(ReturnStatus::Refunded)
        ->and((string) $return->fresh()->refund_amount)->toBe('200.00')
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Available);
});

test('completing a whole-order return sends Stripe the amount staff chose', function (?string $override, array $sentAmount) {
    Queue::fake();
    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 47);
    $order->update(['status' => OrderStatus::Delivered, 'shipped_at' => now()->subDays(3), 'delivered_at' => now()->subDay(), 'delivered_on' => now()->subDay()->toDateString()]);

    $service = app(ReturnService::class);
    $return = $service->request($order, $user, null, null, true);
    $admin = User::factory()->admin()->create();
    $service->approve($return->fresh(), $admin);
    $service->addTracking($return->fresh(), $user, 'Bpost', 'AMOUNT');

    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')
        ->once()
        ->with(['payment_intent' => 'pi_test_return_47', ...$sentAmount, 'metadata' => ['order_return_id' => (string) $return->id]], ['idempotency_key' => 'return-full-'.$return->id])
        ->andReturn((object) ['id' => 're_amount']);
    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);

    app(ReturnService::class)->refundFull($return->fresh(), $admin, $override, $override === null ? null : 'Used racket');

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded)
        ->and((string) $return->fresh()->refund_amount)->toBe($override ?? '249.00')
        ->and(EditionPiece::query()->find($order->edition_piece_id)?->status)->toBe(EditionPieceStatus::Available)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->exists())->toBeFalse();
})->with([
    'lowered' => ['200.00', ['amount' => 20000]],
    'left as is' => [null, []],
]);

function failingStripeRefund(): void
{
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')->andThrow(new InvalidRequestException('No such payment_intent'));

    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);
}

/** An order of the founding racket, delivered yesterday. */
function deliveredHeritageOrder(User $user, int $edition): Order
{
    $order = heritagePaidOrder($user, $edition);
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);

    return $order->fresh();
}

test('cancelling before shipping mails the customer in the order language and the team in Dutch', function (string $locale, string $subject) {
    Mail::fake();
    fakeStripeRefund();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 17);
    $order->update(['locale' => $locale]);

    $this->actingAs($user)
        ->post(route('member.orders.cancel', ['locale' => 'nl', 'order' => $order->id]))
        ->assertRedirect();

    $reference = $order->reference();

    Mail::assertSent(OrderCancelled::class, 1);
    $customerMail = Mail::sent(OrderCancelled::class)->sole();
    expect($customerMail->hasTo($order->email))->toBeTrue()
        ->and($customerMail->locale)->toBe($locale);
    $customerMail->assertHasSubject(str_replace(':reference', $reference, $subject));
    $customerMail->assertSeeInHtml($reference);
    $customerMail->assertSeeInHtml('017');
    $customerMail->assertSeeInHtml($locale === 'en' ? '€249.00' : "€\u{00A0}249,00");

    Mail::assertQueued(AdminOrderCancelled::class, 1);
    $teamMail = Mail::queued(AdminOrderCancelled::class)->sole();
    expect($teamMail->hasTo(app(NotificationRecipients::class)->emailsFor(NotificationEmailType::Returns)[0]))->toBeTrue();
    $teamMail->assertHasSubject("Bestelling geannuleerd door klant — {$reference}");
    $teamMail->assertSeeInHtml('017');
    $teamMail->assertSeeInHtml(route('admin.orders.show', ['locale' => 'nl', 'order' => $order->id]));
})->with([
    'Dutch' => ['nl', 'Je bestelling :reference is geannuleerd'],
    'English' => ['en', 'Your order :reference has been cancelled'],
    'French' => ['fr', 'Votre commande :reference a été annulée'],
]);

test('a second cancellation of the same order sends no second set of mails', function () {
    Queue::fake();
    fakeStripeRefund();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 18);
    $sameOrderInAnotherRequest = Order::query()->findOrFail($order->id);

    app(ReturnService::class)->cancelOrderBeforeShipping($order, $user);
    app(ReturnService::class)->cancelOrderBeforeShipping($sameOrderInAnotherRequest, $user);

    Queue::assertPushed(SendOrderCancelledBuyerMail::class, 1);
    Queue::assertPushed(SendOrderCancelledAdminMail::class, 1);
});

test('a refund Stripe refuses leaves the order as it was and mails nobody', function () {
    Queue::fake();
    failingStripeRefund();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 19);

    $this->actingAs($user)
        ->from(route('member.orders.show', ['locale' => 'nl', 'order' => $order->id]))
        ->post(route('member.orders.cancel', ['locale' => 'nl', 'order' => $order->id]))
        ->assertRedirect(route('member.orders.show', ['locale' => 'nl', 'order' => $order->id]));

    expect($order->fresh())
        ->status->toBe(OrderStatus::Paid)
        ->customer_cancelled_at->toBeNull()
        ->edition_number->toBe(19);
    Queue::assertNotPushed(SendOrderCancelledBuyerMail::class);
    Queue::assertNotPushed(SendOrderCancelledAdminMail::class);
});

test('staff see a customer cancellation on the returns page, the order list and the order', function () {
    Queue::fake();
    fakeStripeRefund();

    $user = User::factory()->create();
    $order = heritagePaidOrder($user, 21);
    $this->actingAs($user)->post(route('member.orders.cancel', ['locale' => 'nl', 'order' => $order->id]));

    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);

    $this->actingAs($admin)->get(route('admin.returns.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('cancellations', 1)
            ->where('cancellations.0.reference', $order->reference())
            ->where('cancellations.0.items.0', fn (string $item): bool => str_contains($item, '021')));

    $this->get(route('admin.orders.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('orders.data.0.cancelled_by_customer', true)
            ->where('orders.data.0.status', 'Geannuleerd · Terugbetaald'));

    $this->get(route('admin.orders.show', ['locale' => 'nl', 'order' => $order->id]))
        ->assertInertia(fn (Assert $page) => $page->where('order.cancellation.editions', ['021']));
});

test('withdrawing a return mails the customer and the team', function () {
    Mail::fake();

    $user = User::factory()->create();
    $order = deliveredHeritageOrder($user, 22);
    $return = app(ReturnService::class)->request($order, $user, null, null, true);

    $this->actingAs($user)
        ->delete(route('member.returns.destroy', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertRedirect();

    Mail::assertSent(ReturnCancelledMail::class, fn (ReturnCancelledMail $mail): bool => $mail->hasTo($order->email));
    Mail::sent(ReturnCancelledMail::class)->sole()->assertSeeInHtml($return->number);
    Mail::queued(AdminReturnUpdateMail::class)->sole()
        ->assertHasSubject('Retour geannuleerd door klant · '.$return->number);
});

test('a return cancelled by staff mails the customer only', function () {
    Queue::fake();

    $user = User::factory()->create();
    $return = app(ReturnService::class)->request(deliveredHeritageOrder($user, 23), $user, null, null, true);

    app(ReturnService::class)->cancel($return, User::factory()->admin()->create());

    Queue::assertPushed(SendReturnCustomerMail::class, fn (SendReturnCustomerMail $job): bool => $job->template === 'cancelled');
    Queue::assertNotPushed(SendReturnAdminUpdateMail::class);
});

test('a tracking number from the customer mails the team once', function () {
    Mail::fake();

    $user = User::factory()->create();
    $return = app(ReturnService::class)->request(deliveredHeritageOrder($user, 24), $user, null, null, true);
    app(ReturnService::class)->approve($return->fresh(), User::factory()->admin()->create());

    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'TRACK-24');
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'TRACK-24');

    $mail = Mail::queued(AdminReturnUpdateMail::class)->sole();
    $mail->assertHasSubject('Retourpakket is onderweg · '.$return->number);
    $mail->assertSeeInHtml('TRACK-24');
});

test('a return refund Stripe refuses sends staff back instead of an error page', function () {
    Queue::fake();
    failingStripeRefund();

    $user = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);
    $return = app(ReturnService::class)->request(deliveredHeritageOrder($user, 25), $user, null, null, true);
    app(ReturnService::class)->approve($return->fresh(), $admin);
    app(ReturnService::class)->addTracking($return->fresh(), $admin, 'Bpost', 'TRACK-25');

    $this->actingAs($admin)
        ->from(route('admin.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->post(route('admin.returns.refund', ['locale' => 'nl', 'orderReturn' => $return->id]))
        ->assertRedirect(route('admin.returns.show', ['locale' => 'nl', 'orderReturn' => $return->id]));

    expect($return->fresh()->status)->toBe(ReturnStatus::InTransit);
});

test('the return address keeps its lines in the customer mails', function () {
    SiteSetting::current()->update(['return_address' => "Maison Anversa\nTeststraat 1\n2000 Antwerpen"]);

    $user = User::factory()->create();
    $return = app(ReturnService::class)->request(deliveredHeritageOrder($user, 26), $user, null, null, true);

    (new ReturnApprovedMail($return))->assertSeeInHtml("Maison Anversa<br />\nTeststraat 1<br />\n2000 Antwerpen", false);
});

test('an order shipped a moment before the cancellation is not cancelled', function () {
    Queue::fake();
    fakeStripeRefund();

    $user = User::factory()->create();
    $openedByCustomer = heritagePaidOrder($user, 27);
    Order::query()->whereKey($openedByCustomer->id)->update(['status' => OrderStatus::Shipped, 'shipped_at' => now()]);

    expect(fn () => app(ReturnService::class)->cancelOrderBeforeShipping($openedByCustomer, $user))
        ->toThrow(ValidationException::class);

    expect($openedByCustomer->fresh()->status)->toBe(OrderStatus::Shipped);
    Queue::assertNotPushed(SendOrderCancelledBuyerMail::class);
});
