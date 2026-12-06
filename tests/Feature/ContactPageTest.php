<?php

use App\Enums\ContactTopic;
use App\Enums\InquiryType;
use App\Mail\InquiryConfirmation;
use App\Mail\InquiryReceived;
use App\Models\Inquiry;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Inquiry\InquiryDeviceCookie;
use Illuminate\Support\Facades\Mail;

test('the contact page renders the maison contact component', function () {
    $this->get('/nl/contact')
        ->assertOk()
        ->assertCookie(InquiryDeviceCookie::NAME)
        ->assertInertia(fn ($page) => $page->component('maison/contact'));
});

test('the contact bureau uses react state instead of toggleBureau onclick strings', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));

    expect($source)
        ->toContain('useState')
        ->toContain('openPanel')
        ->toContain('togglePanel')
        ->toContain('aria-expanded')
        ->not->toContain('toggleBureau');
});

test('the contact bureau opens one panel under the chosen bubble rather than stacking every section', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));

    expect($source)
        ->toContain('BureauPanelBody')
        ->toContain('scrollIntoView')
        ->toContain('openPanel === bubble.panel')
        ->not->toContain('openPanels');
});

test('the contact bureau exposes email and the contact form, without whatsapp, consultation, atelier or a map', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));
    $dataSource = file_get_contents(resource_path('js/components/maison/contact/contact-data.ts'));

    expect($dataSource)->toContain("'bestel'")
        ->and($dataSource)->toContain("'care'")
        ->and($dataSource)->toContain("'faq'")
        ->and($dataSource)->toContain("'feedback'")
        ->and($dataSource)->toContain('Email us')
        ->and($dataSource)->not->toContain("'concierge'")
        ->and($dataSource)->not->toContain('WhatsApp us')
        ->and($dataSource)->not->toContain('Private consultation')
        ->and($dataSource)->not->toContain("'afspraak'")
        ->and($dataSource)->not->toContain("'atelier'")
        ->and($source)->not->toContain('<iframe')
        ->and($source)->not->toContain('mapSrc')
        ->and($source)->not->toContain('WhatsApp');
});

test('the contact faq uses native details elements', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-faq.tsx'));

    expect($source)
        ->toContain('<details')
        ->toContain('<summary')
        ->not->toContain('MaisonAccordion');
});

test('the bureau forms post contact inquiries through inertia', function () {
    $formSource = file_get_contents(resource_path('js/components/maison/contact/bureau-form.tsx'));
    $bureauSource = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));

    expect($formSource)->toContain('storeContact')
        ->and($formSource)->toContain("from '@/routes/maison/contact'")
        ->and($formSource)->not->toContain('submitBureauMailto')
        ->and($bureauSource)->not->toContain('kind="consult"')
        ->and($bureauSource)->toContain('kind="feedback"');
});

test('the contact bureau chat renders bubble actions safely without innerHTML', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));

    expect($source)
        ->not->toContain('dangerouslySetInnerHTML')
        ->not->toContain('innerHTML');
});

test('a contact inquiry is persisted and queued to the bureau inbox', function () {
    Mail::fake();

    $this->post('/nl/contact', [
        'kind' => InquiryType::Appointment->value,
        'name' => 'Yusuf Savran',
        'email' => 'yusuf@example.com',
        'message' => 'Graag een atelierbezoek.',
        'datum' => '2026-09-01',
        'moment' => 'Ochtend',
    ])->assertRedirect()
        ->assertCookie(InquiryDeviceCookie::NAME);

    $inquiry = Inquiry::query()->first();

    expect($inquiry)->not->toBeNull()
        ->and($inquiry->type)->toBe(InquiryType::Appointment)
        ->and($inquiry->user_id)->toBeNull()
        ->and($inquiry->name)->toBe('Yusuf Savran')
        ->and($inquiry->email)->toBe('yusuf@example.com')
        ->and($inquiry->subject)->toBe('Appointment request')
        ->and($inquiry->message)->toBe('Graag een atelierbezoek.')
        ->and($inquiry->locale)->toBe('nl')
        ->and($inquiry->device_token)->not->toBeNull()
        ->and($inquiry->meta)->toMatchArray([
            'datum' => '2026-09-01',
            'moment' => 'Ochtend',
        ]);

    Mail::assertQueued(InquiryReceived::class, function (InquiryReceived $mail) use ($inquiry) {
        return $mail->inquiry->is($inquiry)
            && $mail->hasTo('hello@maisonanversa.com');
    });

    Mail::assertQueued(InquiryConfirmation::class, function (InquiryConfirmation $mail) use ($inquiry) {
        return $mail->inquiry->is($inquiry)
            && $mail->hasTo('yusuf@example.com');
    });
});

test('a logged-in visitor is stored on the contact inquiry', function () {
    Mail::fake();

    $user = User::factory()->create([
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
    ]);

    $this->actingAs($user)
        ->post('/en/contact', [
            'kind' => InquiryType::Feedback->value,
            'name' => 'Marie Dupont',
            'email' => 'marie@example.com',
            'message' => 'Beautiful site.',
            'ervaring' => 'Uitstekend',
        ])->assertRedirect();

    $inquiry = Inquiry::query()->first();

    expect($inquiry)->not->toBeNull()
        ->and($inquiry->type)->toBe(InquiryType::Feedback)
        ->and($inquiry->user_id)->toBe($user->id)
        ->and($inquiry->subject)->toBe('Feedback')
        ->and($inquiry->locale)->toBe('en');
});

test('the contact page shares the editable bureau copy and the subject options', function () {
    $this->get('/en/contact')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('maison/contact')
            ->where('bureau.greeting.morning', 'Good morning from Antwerp')
            ->where('bureau.direct.0.label', 'General')
            ->has('topics', 6)
            ->where('topics.1.value', 'order')
        );
});

test('a write-to-us message is stored, mailed to hello with reply-to and confirmed to the visitor', function () {
    Mail::fake();

    $this->post('/nl/contact/message', [
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'topic' => ContactTopic::Order->value,
        'order_number' => 'MA-0027',
        'message' => 'Waar is mijn bestelling nu precies?',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $inquiry = Inquiry::query()->sole();

    expect($inquiry->type)->toBe(InquiryType::Contact)
        ->and($inquiry->topic)->toBe(ContactTopic::Order)
        ->and($inquiry->subject)->toBe('Contact — My order')
        ->and($inquiry->meta)->toBe(['order_number' => 'MA-0027'])
        ->and($inquiry->answered_at)->toBeNull();

    Mail::assertQueued(InquiryReceived::class, fn (InquiryReceived $mail) => $mail->hasTo('hello@maisonanversa.com')
        && $mail->envelope()->replyTo[0]->address === 'marie@example.com');
    Mail::assertQueued(InquiryConfirmation::class, fn (InquiryConfirmation $mail) => $mail->hasTo('marie@example.com'));
});

test('press questions are mailed to the press address', function () {
    Mail::fake();

    $this->post('/en/contact/message', [
        'name' => 'Jo Reporter',
        'email' => 'jo@example.com',
        'topic' => ContactTopic::Press->value,
        'message' => 'We would like to feature the House.',
    ])->assertRedirect();

    Mail::assertQueued(InquiryReceived::class, fn (InquiryReceived $mail) => $mail->hasTo('press@maisonanversa.com'));
});

test('write-to-us validation errors come back per field in the visitor language', function () {
    Mail::fake();

    $this->post('/nl/contact/message', ['name' => '', 'email' => 'nope', 'topic' => 'bogus', 'message' => ''])
        ->assertSessionHasErrors([
            'name' => 'Vul jouw naam in.',
            'email',
            'topic' => 'Kies een onderwerp.',
            'message' => 'Schrijf je bericht.',
        ]);

    expect(Inquiry::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

test('the write-to-us honeypot rejects bots and a third message in 24 hours is refused', function () {
    Mail::fake();

    $payload = [
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'topic' => ContactTopic::Other->value,
        'message' => 'Een gewone vraag over het Huis.',
    ];

    $this->post('/en/contact/message', [...$payload, 'website' => 'http://spam.test'])
        ->assertSessionHasErrors('website');

    $this->post('/en/contact/message', $payload)->assertSessionHasNoErrors();
    $this->post('/en/contact/message', $payload)->assertSessionHasNoErrors();
    $this->post('/en/contact/message', $payload)->assertSessionHasErrors('message');

    expect(Inquiry::query()->count())->toBe(2);
});

test('the write-to-us form is first, opens by default on desktop and the order and care panels link into it', function () {
    $source = file_get_contents(resource_path('js/components/maison/contact/contact-bureau.tsx'));
    $dataSource = file_get_contents(resource_path('js/components/maison/contact/contact-data.ts'));

    expect($dataSource)->toMatch("/panel: 'schrijf',.*panel: 'bestel'/s")
        ->and($source)->toContain('(min-width: 1100px)')
        ->and($source)->toContain("onOpenForm('order')")
        ->and($source)->toContain("onOpenForm('care')")
        ->and($source)->toContain('ma-lg:sticky')
        ->and($source)->toContain('rounded-[22px_22px_22px_6px]');
});

test('the visitor confirmation shows the subject in the visitor language, never the English source', function (string $locale, string $expectedSubject) {
    $inquiry = Inquiry::factory()->contact()->create([
        'topic' => ContactTopic::Order,
        'subject' => 'Contact — My order',
        'locale' => $locale,
        'name' => 'Marie Dupont',
    ]);

    $html = (new InquiryConfirmation($inquiry))->render();

    expect($html)->toContain($expectedSubject)
        ->not->toContain('My order')
        ->not->toContain('Contact —');
})->with([
    'dutch' => ['nl', 'Mijn bestelling'],
    'french' => ['fr', 'Ma commande'],
]);

test('the house notification names the sender in the subject, labels the order number and replies to the visitor', function () {
    $inquiry = Inquiry::factory()->contact()->create([
        'topic' => ContactTopic::Care,
        'subject' => 'Contact — Care & warranty',
        'name' => "Marie\r\nBcc: attacker@example.com",
        'email' => 'marie@example.com',
        'meta' => ['order_number' => 'MA-0027'],
        'locale' => 'nl',
    ]);

    $mail = new InquiryReceived($inquiry);
    $envelope = $mail->envelope();

    expect($envelope->subject)->toBe('Contact — Onderhoud & garantie — Marie Bcc: attacker@example.com')
        ->and($envelope->subject)->not->toContain("\n")
        ->and($envelope->replyTo[0]->address)->toBe('marie@example.com')
        ->and($envelope->replyTo[0]->name)->not->toContain("\n");

    expect($mail->render())
        ->toContain('Bestelnummer:')
        ->toContain('MA-0027')
        ->not->toContain('order_number');
});

test('other inquiry types keep their existing notification subject', function () {
    $inquiry = Inquiry::factory()->appointment()->create();

    expect((new InquiryReceived($inquiry))->envelope()->subject)->toBe('Appointment request');
});

test('a visitor name with line breaks cannot inject headers into the real notification message', function () {
    config(['mail.default' => 'array']);

    $inquiry = Inquiry::factory()->contact()->create([
        'topic' => ContactTopic::Press,
        'subject' => 'Contact — Press',
        'name' => "Jo \"Q\" Réporter, <x>\r\nBcc: evil@example.com",
        'email' => 'jo@example.com',
        'locale' => 'nl',
    ]);

    Mail::mailer('array')->to('press@maisonanversa.com')->send(new InquiryReceived($inquiry));

    $message = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
    $headers = $message->getHeaders();

    expect($headers->has('Bcc'))->toBeFalse()
        ->and($message->getSubject())->toContain('Contact — Pers — Jo')
        ->and($message->getSubject())->not->toMatch('/[\r\n]/')
        ->and($headers->get('Reply-To')->getBodyAsString())->toContain('jo@example.com')
        ->and($message->getBcc())->toBe([])
        ->and($message->getReplyTo()[0]->getAddress())->toBe('jo@example.com');
});

test('the house notification is always Dutch while the visitor confirmation keeps the visitor language', function () {
    Mail::fake();

    $this->post('/fr/contact/message', [
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'topic' => ContactTopic::Order->value,
        'message' => 'Où est ma commande exactement ?',
    ])->assertRedirect();

    Mail::assertQueued(InquiryReceived::class, fn (InquiryReceived $mail) => $mail->locale === 'nl');
    Mail::assertQueued(InquiryConfirmation::class, fn (InquiryConfirmation $mail) => $mail->locale === 'fr');

    $inquiry = Inquiry::query()->sole();
    $html = (new InquiryReceived($inquiry))->render();

    expect($html)
        ->toContain('Nieuwe aanvraag')
        ->toContain('Onderwerp:')
        ->toContain('Mijn bestelling')
        ->toContain('Taal van de bezoeker:')
        ->toContain('FR')
        ->not->toContain('Nouvelle demande');
});

test('the corner request notification to the house is Dutch as well', function () {
    Mail::fake();

    $inquiry = Inquiry::factory()->corner()->create(['locale' => 'en']);

    expect((new InquiryReceived($inquiry))->locale)->toBe('nl');
});

test('feedback and club corner notifications follow the main email set in site settings', function () {
    Mail::fake();

    SiteSetting::current()->update(['email_hello' => 'team@maisonanversa.com']);

    $this->post('/nl/contact', [
        'kind' => InquiryType::Feedback->value,
        'name' => 'Marie Dupont',
        'email' => 'marie@example.com',
        'message' => 'Mooie site.',
    ])->assertRedirect();

    Mail::assertQueued(InquiryReceived::class, fn (InquiryReceived $mail) => $mail->hasTo('team@maisonanversa.com')
        && ! $mail->hasTo('hello@example.com'));
    Mail::assertQueued(InquiryConfirmation::class, fn (InquiryConfirmation $mail) => $mail->hasTo('marie@example.com'));
});
