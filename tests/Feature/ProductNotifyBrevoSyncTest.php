<?php

use App\Jobs\SyncNotifyRequestsToBrevo;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use App\Services\Brevo\HttpBrevoContacts;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    config([
        'services.brevo.api_key' => 'test-key',
        'services.brevo.list_waitlist' => 31,
        'services.brevo.list_heritage_letter' => 12,
        // A running Vite dev server would otherwise be asked to render pages.
        'inertia.ssr.enabled' => false,
    ]);
    Http::preventStrayRequests();
});

test('a new notify me signup queues the waiting list sync', function () {
    Mail::fake();
    Queue::fake([SyncNotifyRequestsToBrevo::class]);
    $product = Product::factory()->comingSoon()->create();

    $this->post(localized('maison.products.notify', ['product' => $product->slug]), ['email' => 'Reader@Example.com'])
        ->assertSessionHasNoErrors();

    Queue::assertPushed(SyncNotifyRequestsToBrevo::class, fn (SyncNotifyRequestsToBrevo $job): bool => $job->email === 'reader@example.com');
});

test('the sync puts the address on the waiting list only, with every product it asked about', function () {
    Http::fake(['https://api.brevo.com/v3/contacts' => Http::response(['id' => 7])]);
    ProductNotifyRequest::factory()
        ->for(Product::factory()->create(['name' => 'Strap']))
        ->create(['email' => 'reader@example.com', 'locale' => 'nl', 'consent_at' => now()->subDay()]);
    ProductNotifyRequest::factory()
        ->for(Product::factory()->create(['name' => 'Case']))
        ->create(['email' => 'reader@example.com', 'locale' => 'fr', 'consent_at' => now()]);

    (new SyncNotifyRequestsToBrevo('reader@example.com'))->handle(new HttpBrevoContacts);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.brevo.com/v3/contacts'
        && $request->data() === [
            'email' => 'reader@example.com',
            'attributes' => ['LANGUAGE' => 'FR', 'WAITLIST_PRODUCT' => 'Case, Strap'],
            'listIds' => [31],
            'updateEnabled' => true,
        ]);
});

test('withdrawing the last signup takes the address off the waiting list', function (int $status) {
    Http::fake(['https://api.brevo.com/v3/contacts/lists/31/contacts/remove' => Http::response([], $status)]);
    $notifyRequest = ProductNotifyRequest::factory()->create(['email' => 'reader@example.com']);

    $this->get(URL::signedRoute('maison.products.notify.unsubscribe', ['locale' => 'en', 'notifyRequest' => $notifyRequest->id]))
        ->assertOk();

    Http::assertSent(fn (Request $request): bool => $request->data() === ['emails' => ['reader@example.com']]);
    $this->assertModelMissing($notifyRequest);
})->with([
    'was on the list' => 201,
    'was not on the list' => 400,
]);

test('nothing is sent to Brevo while no waiting list is configured', function () {
    config(['services.brevo.list_waitlist' => null]);
    ProductNotifyRequest::factory()->create(['email' => 'reader@example.com']);

    (new SyncNotifyRequestsToBrevo('reader@example.com'))->handle(new HttpBrevoContacts);
    (new SyncNotifyRequestsToBrevo('gone@example.com'))->handle(new HttpBrevoContacts);

    Http::assertNothingSent();
});
