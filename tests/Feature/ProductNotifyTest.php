<?php

use App\Enums\RoleEnum;
use App\Enums\SubscriberSource;
use App\Jobs\SendProductAvailableMails;
use App\Mail\ProductAvailable;
use App\Mail\ProductNotifyConfirmation;
use App\Mail\WaitlistConfirmation;
use App\Models\NewsletterSubscriber;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function notifyUrl(Product $product): string
{
    return localized('maison.products.notify', ['product' => $product->slug]);
}

test('a guest signs up once for a coming soon product', function () {
    Mail::fake();
    $product = Product::factory()->comingSoon()->create();

    $this->post(notifyUrl($product), ['email' => 'Reader@Example.com'])->assertSessionHasNoErrors();
    $this->post(notifyUrl($product), ['email' => 'reader@example.com'])->assertSessionHasNoErrors();

    expect(ProductNotifyRequest::query()->sole())
        ->email->toBe('reader@example.com')
        ->product_id->toBe($product->id)
        ->consent_at->not->toBeNull();
    Mail::assertQueued(ProductNotifyConfirmation::class, 1);
    expect(NewsletterSubscriber::query()->count())->toBe(0);
});

test('the Heritage Letter is joined only when ticked, without the waiting list mail', function () {
    Mail::fake();
    Queue::fake();
    $product = Product::factory()->comingSoon()->create();

    $this->post(notifyUrl($product), ['email' => 'reader@example.com', 'newsletter' => true]);

    expect(NewsletterSubscriber::query()->sole()->source)->toBe(SubscriberSource::NotifyMe);
    Mail::assertNotQueued(WaitlistConfirmation::class);
});

test('a product that is on sale takes no signups', function () {
    Mail::fake();
    $product = Product::factory()->create();

    $this->post(notifyUrl($product), ['email' => 'reader@example.com'])->assertSessionHasErrors('email');

    expect(ProductNotifyRequest::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

test('a product the visitor cannot see takes no signups', function () {
    $product = Product::factory()->comingSoon()->create(['public_at' => now()->addWeek()]);

    $this->post(notifyUrl($product), ['email' => 'reader@example.com'])->assertNotFound();

    expect(ProductNotifyRequest::query()->count())->toBe(0);
});

test('signing up is rate limited', function () {
    Mail::fake();
    $product = Product::factory()->comingSoon()->create();

    foreach (range(1, 5) as $attempt) {
        $this->post(notifyUrl($product), ['email' => "reader{$attempt}@example.com"])->assertRedirect();
    }

    $this->post(notifyUrl($product), ['email' => 'reader6@example.com'])->assertTooManyRequests();
});

test('the product page says whether it takes signups', function () {
    $product = Product::factory()->comingSoon()->create();

    $this->get(localized('maison.products.show', ['product' => $product->slug]))
        ->assertInertia(fn (Assert $page) => $page->where('acceptsNotifyRequests', true));
});

test('the signed link in the mail removes the signup and an unsigned one does not', function () {
    $notifyRequest = ProductNotifyRequest::factory()->create();
    $url = URL::signedRoute('maison.products.notify.unsubscribe', [
        'locale' => 'en',
        'notifyRequest' => $notifyRequest->id,
    ]);

    $this->get(localized('maison.products.notify.unsubscribe', ['notifyRequest' => $notifyRequest->id]))
        ->assertForbidden();
    $this->assertModelExists($notifyRequest);

    $this->get($url)->assertOk();
    $this->get($url)->assertOk();

    $this->assertModelMissing($notifyRequest);
});

test('the confirmation mail renders with the product name and the unsubscribe link', function () {
    $notifyRequest = ProductNotifyRequest::factory()
        ->for(Product::factory()->comingSoon()->state(['name' => 'Quiet Piece']))
        ->create();

    (new ProductNotifyConfirmation($notifyRequest))
        ->assertSeeInHtml('Quiet Piece')
        ->assertSeeInHtml('product-notify/unsubscribe/'.$notifyRequest->id);
});

test('each waiting person is told once and the mail carries no price', function () {
    Mail::fake();
    $product = Product::factory()->create(['amount' => '987.65']);
    $waiting = ProductNotifyRequest::factory()->for($product)->create(['locale' => 'fr']);
    ProductNotifyRequest::factory()->for($product)->notified()->create();

    SendProductAvailableMails::dispatchSync($product);
    SendProductAvailableMails::dispatchSync($product);

    Mail::assertQueued(ProductAvailable::class, 1);
    Mail::assertQueued(ProductAvailable::class, fn (ProductAvailable $mail) => $mail->hasTo($waiting->email)
        && $mail->mailLocale === 'fr'
        && ! str_contains($mail->render(), '987'));
    expect($waiting->refresh()->notified_at)->not->toBeNull();
});

test('nobody is told while the product is not on sale to everyone', function (array $attributes) {
    Mail::fake();
    $product = Product::factory()->create($attributes);
    $waiting = ProductNotifyRequest::factory()->for($product)->create();

    SendProductAvailableMails::dispatchSync($product);

    Mail::assertNothingQueued();
    expect($waiting->refresh()->notified_at)->toBeNull();
})->with([
    'coming soon' => [['status' => 'coming_soon']],
    'unpublished' => [['is_published' => false]],
    'early access only' => [['public_at' => '2099-01-01 00:00:00']],
]);

test('staff see the signups and send the mail only for a product on sale', function () {
    Queue::fake();
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    $product = Product::factory()->comingSoon()->create();
    ProductNotifyRequest::factory()->for($product)->create();

    $this->actingAs($admin)
        ->get(route('admin.products.notify-requests.index', ['product' => $product]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/notify-requests')
            ->where('waitingCount', 1)
            ->where('product.canAnnounce', false)
            ->has('notifyRequests.data', 1));

    $this->actingAs($admin)->post(route('admin.products.notify-requests.send', ['product' => $product]));
    Queue::assertNotPushed(SendProductAvailableMails::class);

    $product->update(['status' => 'active']);

    $this->actingAs($admin)->post(route('admin.products.notify-requests.send', ['product' => $product]));
    Queue::assertPushed(SendProductAvailableMails::class, 1);

    $this->actingAs($admin)
        ->get(route('admin.products.notify-requests.export', ['product' => $product]))
        ->assertDownload('notify-'.$product->slug.'.csv');
});

test('a member cannot reach the signup list', function () {
    $product = Product::factory()->comingSoon()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('admin.products.notify-requests.export', ['product' => $product]))
        ->assertForbidden();
});
