<?php

use App\Enums\NotificationEmailType;
use App\Enums\ReturnStatus;
use App\Enums\RoleEnum;
use App\Jobs\Orders\SendOrderPaidAdminMail;
use App\Jobs\Returns\SendReturnAdminRequestMail;
use App\Mail\InquiryReceived;
use App\Mail\NotificationTestMail;
use App\Mail\Orders\AdminNewOrderNotification;
use App\Mail\Returns\AdminReturnDigestMail;
use App\Mail\Returns\AdminReturnRequestMail;
use App\Models\NotificationRecipient;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AdminMail\NotificationRecipients;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    config(['maison.order_admin_email' => 'orders-default@example.com']);
});

function staffWithRole(RoleEnum $role): User
{
    $user = User::factory()->admin()->create();
    $user->assignRole($role->value);
    $user->syncTypeFromRoles();

    return $user;
}

/**
 * @return list<string>
 */
function queuedRecipients(string $mailable): array
{
    return Mail::queued($mailable)
        ->flatMap(fn ($mail): array => array_column($mail->to, 'address'))
        ->sort()
        ->values()
        ->all();
}

function sendContactMessage(string $topic): void
{
    test()->post('/nl/contact/message', [
        'topic' => $topic,
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'message' => 'Een vraag voor het Huis.',
    ])->assertSessionHasNoErrors();
}

test('a super admin and an admin can manage notification emails', function (RoleEnum $role) {
    $this->actingAs(staffWithRole($role));

    $this->post(localized('admin.notification-emails.store'), [
        'email' => '  Team@Example.com ',
        'name' => 'Team',
        'types' => ['contact', 'orders'],
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $recipient = NotificationRecipient::query()->sole();
    expect($recipient->email)->toBe('team@example.com')
        ->and($recipient->types)->toBe(['contact', 'orders']);

    $this->put(localized('admin.notification-emails.update', ['notificationRecipient' => $recipient->id]), [
        'email' => 'team@example.com',
        'name' => null,
        'types' => ['returns'],
        'is_active' => false,
    ])->assertSessionHasNoErrors();

    expect($recipient->refresh()->types)->toBe(['returns'])
        ->and($recipient->is_active)->toBeFalse();

    $this->get(localized('admin.notification-emails.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/notification-emails/index')
            ->has('recipients', 1)
            ->where('routing.0.emails', ['hello@maisonanversa.com'])
            ->where('routing.0.is_fallback', true)
        );

    $this->delete(localized('admin.notification-emails.destroy', ['notificationRecipient' => $recipient->id]))
        ->assertRedirect();

    expect(NotificationRecipient::query()->count())->toBe(0);
})->with([RoleEnum::SUPER_ADMIN, RoleEnum::ADMIN]);

test('other staff and customers cannot see or change notification emails', function (?RoleEnum $role) {
    Mail::fake();
    $recipient = NotificationRecipient::factory()->create();
    $user = $role === null ? User::factory()->create() : staffWithRole($role);
    $this->actingAs($user);

    $parameters = ['notificationRecipient' => $recipient->id];
    $payload = ['email' => 'intruder@example.com', 'types' => ['orders'], 'is_active' => true];

    $this->get(localized('admin.notification-emails.index'))->assertForbidden();
    $this->post(localized('admin.notification-emails.store'), $payload)->assertForbidden();
    $this->put(localized('admin.notification-emails.update', $parameters), $payload)->assertForbidden();
    $this->delete(localized('admin.notification-emails.destroy', $parameters))->assertForbidden();
    $this->post(localized('admin.notification-emails.test', $parameters))->assertForbidden();

    expect(NotificationRecipient::query()->pluck('email')->all())->toBe([$recipient->email]);
    Mail::assertNothingOutgoing();
})->with([
    'editor' => RoleEnum::EDITOR,
    'author' => RoleEnum::AUTHOR,
    'viewer' => RoleEnum::VIEWER,
    'customer' => null,
]);

test('invalid and duplicate entries are rejected', function (array $override, string $field) {
    NotificationRecipient::factory()->create(['email' => 'taken@example.com']);
    $this->actingAs(staffWithRole(RoleEnum::ADMIN));

    $this->post(localized('admin.notification-emails.store'), [
        'email' => 'new@example.com',
        'types' => ['contact'],
        'is_active' => true,
        ...$override,
    ])->assertSessionHasErrors($field);

    expect(NotificationRecipient::query()->count())->toBe(1);
})->with([
    'not an address' => [['email' => 'nonsense'], 'email'],
    'domain without a dot' => [['email' => 'team@gmail'], 'email'],
    'already listed in another case' => [['email' => 'TAKEN@example.com'], 'email'],
    'nothing to receive' => [['types' => []], 'types'],
    'unknown notification' => [['types' => ['everything']], 'types.0'],
]);

test('website forms reach every active recipient of their kind and nobody else', function () {
    Mail::fake();
    NotificationRecipient::factory()->receiving(NotificationEmailType::Contact)->create(['email' => 'a@example.com']);
    NotificationRecipient::factory()->receiving(NotificationEmailType::Contact)->create(['email' => 'b@example.com']);
    NotificationRecipient::factory()->receiving(NotificationEmailType::Contact)->inactive()->create(['email' => 'off@example.com']);
    NotificationRecipient::factory()->receiving(NotificationEmailType::Orders)->create(['email' => 'orders@example.com']);

    sendContactMessage('heritage');

    expect(queuedRecipients(InquiryReceived::class))->toBe(['a@example.com', 'b@example.com']);
    Mail::assertQueued(InquiryReceived::class, fn (InquiryReceived $mail): bool => $mail->locale === 'nl'
        && $mail->hasReplyTo('marie@example.com'));
});

test('each form is routed to its own kind', function (Closure $submit, NotificationEmailType $type) {
    Mail::fake();
    foreach (NotificationEmailType::cases() as $case) {
        NotificationRecipient::factory()->receiving($case)->create(['email' => $case->value.'@example.com']);
    }

    $submit();

    expect(queuedRecipients(InquiryReceived::class))->toBe([$type->value.'@example.com']);
})->with([
    'contact message' => [fn () => sendContactMessage('order'), NotificationEmailType::Contact],
    'press question' => [fn () => sendContactMessage('press'), NotificationEmailType::Press],
    'feedback' => [fn () => test()->post('/nl/contact', [
        'kind' => 'feedback',
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'message' => 'Mooi.',
    ])->assertSessionHasNoErrors(), NotificationEmailType::Feedback],
    'club corner' => [fn () => test()->post('/nl/corner/inquire', [
        'club_name' => 'Padel Antwerpen',
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'location' => 'Antwerpen',
        'courts' => '4-6 courts',
        'format' => 'Format A — Heritage Corner',
        'message' => 'Partnership.',
    ])->assertSessionHasNoErrors(), NotificationEmailType::ClubCorner],
]);

test('order and return mail goes to the listed recipients', function () {
    Mail::fake();
    NotificationRecipient::factory()
        ->receiving(NotificationEmailType::Orders, NotificationEmailType::Returns)
        ->create(['email' => 'shop@example.com']);
    $return = OrderReturn::factory()->create([
        'status' => ReturnStatus::Requested,
        'refund_due_by' => now()->addDay(),
    ]);

    SendOrderPaidAdminMail::dispatchSync(Order::factory()->paid()->create());
    SendReturnAdminRequestMail::dispatchSync($return);
    $this->artisan('returns:send-admin-digest')->assertSuccessful();

    foreach ([AdminNewOrderNotification::class, AdminReturnRequestMail::class, AdminReturnDigestMail::class] as $mailable) {
        expect(queuedRecipients($mailable))->toBe(['shop@example.com']);
    }
});

test('without a listed recipient the previous address still receives the mail', function () {
    Mail::fake();
    NotificationRecipient::factory()->receiving(NotificationEmailType::Orders)->inactive()->create();

    SendOrderPaidAdminMail::dispatchSync(Order::factory()->paid()->create());
    sendContactMessage('press');

    expect(queuedRecipients(AdminNewOrderNotification::class))->toBe(['orders-default@example.com'])
        ->and(queuedRecipients(InquiryReceived::class))->toBe(['press@maisonanversa.com']);
});

test('order and return mail falls back to the hello address, never the sender', function () {
    config(['maison.order_admin_email' => null, 'mail.from.address' => 'no-reply@example.com']);
    SiteSetting::current()->update(['email_hello' => 'hello@example.com']);

    expect(app(NotificationRecipients::class)->emailsFor(NotificationEmailType::Orders))->toBe(['hello@example.com'])
        ->and(app(NotificationRecipients::class)->emailsFor(NotificationEmailType::Returns))->toBe(['hello@example.com']);
});

test('nothing is queued when there is no address at all', function () {
    Mail::fake();
    config(['maison.order_admin_email' => null]);
    SiteSetting::current()->update(['email_hello' => '']);

    SendOrderPaidAdminMail::dispatchSync(Order::factory()->paid()->create());

    Mail::assertNothingQueued();
    expect(app(NotificationRecipients::class)->emailsFor(NotificationEmailType::Orders))->toBe([]);
});

test('a test email is sent at once to the chosen address', function () {
    Mail::fake();
    $recipient = NotificationRecipient::factory()->create(['email' => 'team@example.com']);

    $this->actingAs(staffWithRole(RoleEnum::ADMIN))
        ->post(localized('admin.notification-emails.test', ['notificationRecipient' => $recipient->id]))
        ->assertInertiaFlash('toast.type', 'success');

    Mail::assertSent(NotificationTestMail::class, fn (NotificationTestMail $mail): bool => $mail->hasTo('team@example.com'));
});

test('a failing mail server is reported on screen', function () {
    $recipient = NotificationRecipient::factory()->create();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection refused'));

    $this->actingAs(staffWithRole(RoleEnum::ADMIN))
        ->post(localized('admin.notification-emails.test', ['notificationRecipient' => $recipient->id]))
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'error');
});

test('the queued order and return mail renders and leaves the mailer', function () {
    config(['queue.default' => 'sync']);
    NotificationRecipient::factory()
        ->receiving(NotificationEmailType::Orders, NotificationEmailType::Returns)
        ->create(['email' => 'shop@example.com']);
    $return = OrderReturn::factory()->create(['refund_due_by' => now()->addDay()]);
    $transport = Mail::mailer()->getSymfonyTransport();
    $transport->flush();

    SendOrderPaidAdminMail::dispatchSync($return->order);
    SendReturnAdminRequestMail::dispatchSync($return);
    $this->artisan('returns:send-admin-digest')->assertSuccessful();

    expect($transport->messages()->map(
        fn ($message): string => $message->getOriginalMessage()->getTo()[0]->getAddress(),
    )->all())->toBe(['shop@example.com', 'shop@example.com', 'shop@example.com']);
});
