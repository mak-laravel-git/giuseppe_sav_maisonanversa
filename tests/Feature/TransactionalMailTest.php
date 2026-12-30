<?php

use App\Enums\NotificationEmailType;
use App\Jobs\Orders\SendOrderPaidBuyerMail;
use App\Mail\NotificationTestMail;
use App\Models\Order;
use App\Models\SiteSetting;
use App\Services\AdminMail\NotificationRecipients;
use App\Support\Money;
use App\Support\ReturnAddress;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config([
        'mail.default' => 'array',
        'mail.mailers.transactional' => ['transport' => 'array', 'from' => ['address' => 'hello@house.test', 'name' => 'House']],
    ]);
});

/** How many messages a mailer sent, and from which addresses. */
function sentBy(string $mailer): array
{
    return Mail::mailer($mailer)->getSymfonyTransport()->messages()
        ->map(fn ($message): string => $message->getOriginalMessage()->getFrom()[0]->getAddress())->all();
}

test('order mail uses its own mailbox once that is set up', function (?string $configured, int $own, int $default) {
    config(['mail.transactional' => $configured]);
    $order = Order::factory()->paid()->create();

    (new SendOrderPaidBuyerMail($order))->handle();
    app(NotificationRecipients::class)->queue(NotificationEmailType::Returns, fn () => new NotificationTestMail);

    expect(sentBy('transactional'))->toBe(array_fill(0, $own, 'hello@house.test'))
        ->and(sentBy('array'))->toHaveCount($default);
})->with(['set up' => ['transactional', 2, 0], 'not set up' => [null, 0, 2]]);

test('contact notifications keep the default mailer', function () {
    config(['mail.transactional' => 'transactional']);

    app(NotificationRecipients::class)->queue(NotificationEmailType::Contact, fn () => new NotificationTestMail);

    expect(sentBy('transactional'))->toBe([])->and(sentBy('array'))->toHaveCount(1);
});

test('amounts follow the language of the reader', function (string $locale, string $expected) {
    app()->setLocale($locale);

    expect(Money::display('1450.00'))->toBe($expected);
})->with([['nl', "€\u{00A0}1.450,00"], ['fr', "€\u{00A0}1.450,00"], ['en', '€1,450.00']]);

test('the return address is built from its fields once they are complete', function () {
    $settings = SiteSetting::current();
    $settings->update(['return_address' => 'Old text', 'return_name' => 'Maison Anversa', 'return_street' => 'Meir']);
    app()->setLocale('nl');
    expect(ReturnAddress::resolve())->toBe('Old text');

    $settings->update(['return_house_number' => '1', 'return_postal_code' => '2000', 'return_city' => 'Antwerpen', 'return_country' => 'BE']);
    expect(ReturnAddress::resolve())->toBe("Maison Anversa\nMeir 1\n2000 Antwerpen\nBelgië");
});

test('the number of an edition is written Nº in every language', function () {
    foreach (['nl', 'fr'] as $locale) {
        expect(file_get_contents(lang_path($locale.'.json')))->not->toContain('Nr.')->not->toContain('N°');
    }
});
