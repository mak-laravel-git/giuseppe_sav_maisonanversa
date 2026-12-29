<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Exceptions\EditionUnavailableException;
use App\Jobs\Orders\SendOrderPaidAdminMail;
use App\Jobs\Orders\SendOrderPaidBuyerMail;
use App\Jobs\SyncOrderToBrevo;
use App\Mail\GuestAccountInvitation;
use App\Models\CartItem;
use App\Models\CommerceSetting;
use App\Models\EditionPiece;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\GuestCart;
use App\Models\GuestOrderClaim;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\LimitedEditionLedger;
use App\Services\Returns\ReturnService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Pest\TestSuite;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function guestStockProduct(array $attributes = []): Product
{
    return Product::factory()->create(['stock_quantity' => 5, ...$attributes]);
}

function guestLimitedProduct(): Product
{
    $product = Product::factory()->limitedEdition(6)->create(['amount' => '120.00']);
    app(LimitedEditionLedger::class)->sync($product);

    return $product;
}

function guestPiece(Product $product, int $number): EditionPiece
{
    return EditionPiece::query()
        ->where('product_id', $product->id)
        ->where('edition_number', $product->formatEditionLabel($number))
        ->firstOrFail();
}

/** The secret the browser was given for its bag. */
function bagSecret(TestResponse $response): string
{
    $cookie = $response->getCookie('maison_bag');

    expect($cookie)->not->toBeNull();

    return (string) $cookie->getValue();
}

/** @param array<string, mixed> $overrides */
function guestDetails(array $overrides = []): array
{
    return [
        'name' => 'Guest Buyer',
        'email' => 'guest@example.com',
        'shipping_line1' => 'Meir 1',
        'shipping_city' => 'Antwerpen',
        'shipping_postal_code' => '2000',
        'shipping_country' => 'BE',
        'accept_terms' => '1',
        ...$overrides,
    ];
}

test('a visitor without an account gets a bag on their device and only its hash is stored', function () {
    $product = guestStockProduct();

    $response = $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasNoErrors();

    $secret = bagSecret($response);
    $cookie = $response->getCookie('maison_bag', false);
    $bag = GuestCart::query()->sole();

    expect($secret)->toHaveLength(64)->and(ctype_xdigit($secret))->toBeTrue()
        ->and($bag->token_hash)->toBe(hash('sha256', $secret))->not->toBe($secret)
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('lax')
        ->and($bag->expires_at->between(now()->addDays(29), now()->addDays(31)))->toBeTrue()
        ->and(CartItem::query()->sole())->guest_cart_id->toBe($bag->id)->user_id->toBeNull();
});

test('the bag opens again from the cookie and shows what is in it', function () {
    $product = guestStockProduct();
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $product->id]));

    $this->withCookie('maison_bag', $secret)
        ->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page
            ->where('cartCount', 1)
            ->where('bag.lines.0.product.id', $product->id));

    $this->defaultCookies = [];
    $this->get(localized('maison.products'))->assertInertia(fn ($page) => $page->where('cartCount', 0));
});

test('another visitor cannot read or change a guest bag', function () {
    $product = guestStockProduct();
    $first = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $product->id]));
    $line = CartItem::query()->sole();

    $second = bagSecret($this->flushSession()->post(localized('maison.cart.store'), ['product_id' => guestStockProduct()->id]));

    $this->withCookie('maison_bag', $second)
        ->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['quantity' => 3])
        ->assertNotFound();
    $this->withCookie('maison_bag', $second)
        ->delete(localized('maison.cart.destroy', ['cartItem' => $line->id]))
        ->assertNotFound();
    $this->defaultCookies = [];
    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['quantity' => 3])->assertNotFound();

    expect($line->fresh()->quantity)->toBe(1)
        ->and($first)->not->toBe($second);

    $this->withCookie('maison_bag', $first)
        ->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['quantity' => 3])
        ->assertSessionHasNoErrors();

    expect($line->fresh()->quantity)->toBe(3);
});

test('an expired, forged or malformed bag cookie opens nothing', function () {
    $product = guestStockProduct();
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $product->id]));

    foreach ([str_repeat('a', 64), 'short', str_repeat('z', 64), "{$secret}x"] as $forged) {
        $this->withCookie('maison_bag', $forged)
            ->get(localized('maison.products'))
            ->assertInertia(fn ($page) => $page->where('cartCount', 0));
    }

    GuestCart::query()->update(['expires_at' => now()->subMinute()]);

    $this->withCookie('maison_bag', $secret)
        ->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('cartCount', 0));
});

test('using a bag keeps it for another thirty days', function () {
    $product = guestStockProduct();
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $product->id]));
    GuestCart::query()->update(['last_seen_at' => now()->subDays(10), 'expires_at' => now()->addDays(20)]);

    $this->withCookie('maison_bag', $secret)->get(localized('maison.products'));

    expect(GuestCart::query()->sole()->expires_at->greaterThan(now()->addDays(29)))->toBeTrue();
});

test('a guest bag holds a number for the hold time and nobody else can take it', function () {
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 3);

    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]));
    $bag = GuestCart::query()->sole();

    expect($piece->fresh())
        ->status->toBe(EditionPieceStatus::Reserved)
        ->reserved_by_guest_cart_id->toBe($bag->id)
        ->reserved_by_user_id->toBeNull();

    $this->flushSession()
        ->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id])
        ->assertSessionHasErrors();

    expect(CartItem::query()->count())->toBe(1);

    $piece->update(['reserved_until' => now()->subMinute()]);

    $this->withCookie('maison_bag', $secret)
        ->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('cartCount', 0)->has('bag.notices', 1));

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and(CartItem::query()->count())->toBe(0);
});

test('a guest bag stops at the configured number of lines', function () {
    config(['maison.checkout.guest_bag_max_lines' => 2]);
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => guestStockProduct()->id]));

    $this->withCookie('maison_bag', $secret)->post(localized('maison.cart.store'), ['product_id' => guestStockProduct()->id])->assertSessionHasNoErrors();
    $this->withCookie('maison_bag', $secret)->post(localized('maison.cart.store'), ['product_id' => guestStockProduct()->id])->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(2);
});

test('one visitor cannot open bags without end', function () {
    config(['maison.checkout.guest_bags_per_hour' => 2]);
    RateLimiter::clear('guest-bag:127.0.0.1');
    $product = guestStockProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasErrors('cart');

    expect(GuestCart::query()->count())->toBe(2);
});

test('a guest pays for the bag as a guest: the order has no member and keeps the email', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 3);
    $stock = guestStockProduct();

    $this->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')
            ->once()
            ->withArgs(fn ($order, $locale, $user) => $user === null && $order->email === 'guest@example.com')
            ->andReturn(['url' => 'https://checkout.stripe.com/c/pay/guest', 'session_id' => 'cs_test_guest']);
    });

    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]));
    $this->withCookie('maison_bag', $secret)->post(localized('maison.cart.store'), ['product_id' => $stock->id]);

    $this->withCookie('maison_bag', $secret)
        ->post(localized('maison.cart.checkout'), guestDetails())
        ->assertSessionHasNoErrors()
        ->assertRedirect('https://checkout.stripe.com/c/pay/guest');

    $order = Order::query()->sole();
    $bag = GuestCart::query()->sole();

    expect($order)->user_id->toBeNull()->guest_cart_id->toBe($bag->id)->email->toBe('guest@example.com')
        ->and($order->items)->toHaveCount(2)
        ->and($stock->fresh()->stock_quantity)->toBe(4)
        ->and($piece->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)->reserved_by_guest_cart_id->toBe($bag->id);

    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => 'cs_test_guest',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_guest',
        'metadata' => ['order_id' => (string) $order->id, 'payment_id' => (string) $order->payments()->value('id')],
    ]);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Allocated)
        ->and(CartItem::query()->count())->toBe(0);
});

test('a guest who comes back from the payment page finds the number still in the bag', function () {
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 3);
    $this->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')->andReturn(['url' => 'https://checkout.stripe.com/c/pay/guest', 'session_id' => 'cs_test_guest']);
    });
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]));
    $this->withCookie('maison_bag', $secret)->post(localized('maison.cart.checkout'), guestDetails())->assertSessionHasNoErrors();

    $this->withCookie('maison_bag', $secret)
        ->get(localized('maison.checkout.cancel', ['session_id' => 'cs_test_guest']))
        ->assertInertia(fn ($page) => $page->where('cartCount', 1));

    expect(Order::query()->sole()->status)->toBe(OrderStatus::Canceled)
        ->and($piece->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBeNull()
        ->reserved_by_guest_cart_id->toBe(GuestCart::query()->sole()->id);
});

test('a guest checkout needs the contact details and agreement like any other', function () {
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => guestStockProduct()->id]));

    $this->withCookie('maison_bag', $secret)
        ->post(localized('maison.cart.checkout'), guestDetails(['email' => '', 'accept_terms' => '']))
        ->assertSessionHasErrors(['email', 'accept_terms']);

    expect(Order::query()->count())->toBe(0);
});

test('one guest cannot take over the unpaid order of another', function () {
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 2);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    $other = GuestCart::query()->create(['token_hash' => hash('sha256', 'other'), 'expires_at' => now()->addDay()]);
    $order = Order::factory()->create(['user_id' => null, 'guest_cart_id' => $other->id, 'product_id' => $limited->id]);

    expect(fn () => app(EditionAllocator::class)->hold($order, $piece->id))
        ->toThrow(EditionUnavailableException::class);
});

test('logging in brings the guest bag into the account, held numbers included', function () {
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 4);
    $stock = guestStockProduct();
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]));
    $this->withCookie('maison_bag', $secret)->post(localized('maison.cart.store'), ['product_id' => $stock->id, 'quantity' => 2]);

    $member = User::factory()->create(['password' => 'password']);

    $response = $this->withCookie('maison_bag', $secret)
        ->post(route('login.store'), ['email' => $member->email, 'password' => 'password']);

    expect($member->cartItems()->count())->toBe(2)
        ->and($member->cartItems()->where('product_id', $stock->id)->value('quantity'))->toBe(2)
        ->and($piece->fresh())->status->toBe(EditionPieceStatus::Reserved)->reserved_by_user_id->toBe($member->id)->reserved_by_guest_cart_id->toBeNull()
        ->and(GuestCart::query()->count())->toBe(0)
        ->and(CartItem::query()->whereNull('user_id')->count())->toBe(0)
        ->and($response->getCookie('maison_bag', false)?->getExpiresTime())->toBeLessThan(time());
});

test('a line the member already has is kept and stock lines add up', function () {
    $stock = guestStockProduct(['stock_quantity' => 9]);
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $stock->id, 'quantity' => 3]));
    $member = User::factory()->create(['password' => 'password']);
    $member->cartItems()->create(['product_id' => $stock->id, 'quantity' => 4]);

    $this->withCookie('maison_bag', $secret)->post(route('login.store'), ['email' => $member->email, 'password' => 'password']);

    expect($member->cartItems()->sole()->quantity)->toBe(7)
        ->and(CartItem::query()->count())->toBe(1);
});

test('a staff login lets go of the guest bag instead of taking it', function () {
    $limited = guestLimitedProduct();
    $piece = guestPiece($limited, 4);
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]));
    $admin = User::factory()->admin()->create(['password' => 'password']);

    $this->withCookie('maison_bag', $secret)->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and(CartItem::query()->count())->toBe(0)
        ->and(GuestCart::query()->count())->toBe(0);
});

test('a guest bag with an unpaid order stays until that order ends', function () {
    $stock = guestStockProduct();
    $secret = bagSecret($this->post(localized('maison.cart.store'), ['product_id' => $stock->id]));
    $bag = GuestCart::query()->sole();
    Order::factory()->create(['user_id' => null, 'guest_cart_id' => $bag->id, 'status' => OrderStatus::Incomplete]);
    $member = User::factory()->create(['password' => 'password']);

    $this->withCookie('maison_bag', $secret)->post(route('login.store'), ['email' => $member->email, 'password' => 'password']);

    expect($member->cartItems()->count())->toBe(1)
        ->and(GuestCart::query()->count())->toBe(1);
});

/**
 * Pays a guest order for a stock product and returns the claim link the buyer is
 * mailed.
 *
 * @return array{order: Order, url: string}
 */
function paidGuestOrder(string $email = 'guest@example.com', ?Product $product = null): array
{
    Mail::fake();
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);

    $product ??= guestStockProduct();

    test()->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')->andReturn(['url' => 'https://checkout.stripe.com/c/pay/guest', 'session_id' => 'cs_test_guest']);
    });

    $isLimited = $product->isLimitedEdition();
    $secret = bagSecret(test()->post(localized('maison.cart.store'), [
        'product_id' => $product->id,
        ...($isLimited ? ['edition_piece_id' => guestPiece($product, 5)->id] : []),
    ]));

    test()->withCookie('maison_bag', $secret)->post(localized('maison.cart.checkout'), guestDetails(['email' => $email]));
    (fn () => $this->defaultCookies = [])->call(TestSuite::getInstance()->test);

    $order = Order::query()->latest('id')->firstOrFail();

    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => 'cs_test_guest',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_guest',
        'metadata' => ['order_id' => (string) $order->id, 'payment_id' => (string) $order->payments()->value('id')],
    ]);

    Mail::assertSent(GuestAccountInvitation::class, fn ($mail) => $mail->hasTo($email));

    $url = Mail::sent(GuestAccountInvitation::class)->first()->content()->with['ctaUrl'];

    return ['order' => $order->fresh(), 'url' => $url];
}

test('paying as a guest mails a single-use link and stores only its hash', function () {
    ['order' => $order, 'url' => $url] = paidGuestOrder();

    $token = basename(parse_url($url, PHP_URL_PATH));
    $claim = GuestOrderClaim::query()->sole();

    expect($token)->toHaveLength(64)
        ->and($claim->token_hash)->toBe(hash('sha256', $token))->not->toBe($token)
        ->and($claim)->order_id->toBe($order->id)->email->toBe('guest@example.com')->used_at->toBeNull()
        ->and($claim->expires_at->between(now()->addDays(29), now()->addDays(31)))->toBeTrue();
});

test('the link opens an account with the order email, verified, and adds the order', function () {
    ['order' => $order, 'url' => $url] = paidGuestOrder();

    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
        ->component('maison/claim-account')
        ->where('state', 'register')
        ->where('email', 'guest@example.com'));

    $this->post($url, [
        'name' => 'Guest Buyer',
        'gender' => 'mixed',
        'password' => 'a-strong-Passw0rd!',
        'password_confirmation' => 'a-strong-Passw0rd!',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $member = User::query()->where('email', 'guest@example.com')->sole();

    expect($member->email_verified_at)->not->toBeNull()
        ->and($order->fresh()->user_id)->toBe($member->id)
        ->and(GuestOrderClaim::query()->sole()->used_at)->not->toBeNull();

    $this->assertAuthenticatedAs($member);
});

test('a link works once', function () {
    ['url' => $url] = paidGuestOrder();
    $payload = ['name' => 'Guest Buyer', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!'];

    $this->post($url, $payload)->assertRedirect();
    auth()->logout();

    $this->get($url)->assertStatus(410)->assertInertia(fn ($page) => $page->where('state', 'invalid'));
    $this->post($url, $payload)->assertStatus(410);
    expect(User::query()->where('email', 'guest@example.com')->count())->toBe(1);
});

test('an expired or invented link opens nothing', function () {
    ['url' => $url] = paidGuestOrder();

    $this->get(localized('maison.claim.show', ['token' => str_repeat('a', 64)]))->assertStatus(410);
    $this->get(localized('maison.claim.show', ['token' => 'short']))->assertStatus(410);

    GuestOrderClaim::query()->update(['expires_at' => now()->subMinute()]);

    $this->get($url)->assertStatus(410);
    $this->post($url, ['name' => 'X', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!'])->assertStatus(410);
    expect(User::query()->where('email', 'guest@example.com')->exists())->toBeFalse();
});

test('an existing account has to log in with the order email to add the order', function () {
    ['order' => $order, 'url' => $url] = paidGuestOrder();
    $member = User::factory()->create(['email' => 'Guest@Example.com']);
    $other = User::factory()->create();

    $this->get($url)->assertInertia(fn ($page) => $page->where('state', 'login'));

    $this->post($url, ['name' => 'X', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!'])
        ->assertSessionHasErrors('password');

    $this->actingAs($other)->get($url)->assertInertia(fn ($page) => $page->where('state', 'wrong_account'));
    $this->actingAs($other)->put($url)->assertSessionHasErrors('email');
    expect($order->fresh()->user_id)->toBeNull();

    $this->actingAs($member)->get($url)->assertInertia(fn ($page) => $page->where('state', 'attach'));
    $this->actingAs($member)->put($url)->assertSessionHasNoErrors()->assertRedirect();

    expect($order->fresh()->user_id)->toBe($member->id);
});

test('a link adds only the paid guest orders of its own email', function () {
    ['order' => $first, 'url' => $url] = paidGuestOrder('mine@example.com');
    $mine = Order::factory()->create(['user_id' => null, 'email' => 'MINE@example.com', 'status' => OrderStatus::Paid]);
    $notPaid = Order::factory()->create(['user_id' => null, 'email' => 'mine@example.com', 'status' => OrderStatus::Incomplete]);
    $someoneElses = Order::factory()->create(['user_id' => null, 'email' => 'other@example.com', 'status' => OrderStatus::Paid]);
    $member = User::factory()->create(['email' => 'mine@example.com']);

    $this->actingAs($member)->put($url)->assertSessionHasNoErrors();

    expect($first->fresh()->user_id)->toBe($member->id)
        ->and($mine->fresh()->user_id)->toBe($member->id)
        ->and($notPaid->fresh()->user_id)->toBeNull()
        ->and($someoneElses->fresh()->user_id)->toBeNull();
});

test('a guest who bought a founding number gets the Founding Circle place after claiming', function () {
    $founding = Product::founding();
    ['order' => $order, 'url' => $url] = paidGuestOrder('founder@example.com', $founding);

    expect($order->edition_number)->not->toBeNull()
        ->and(FoundingCircleRegisterEntry::query()->where('edition_number', $order->edition_number)->exists())->toBeFalse();

    $this->post($url, ['name' => 'Guest Founder', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!'])
        ->assertSessionHasNoErrors();

    $member = User::query()->where('email', 'founder@example.com')->sole();

    expect(FoundingCircleRegisterEntry::query()->where('user_id', $member->id)->value('edition_number'))
        ->toBe($order->edition_number);
});

test('the purge removes expired guest bags, gives their numbers back and spares a bag that is paying', function () {
    $limited = guestLimitedProduct();
    $held = guestPiece($limited, 2);
    $paying = guestPiece($limited, 3);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $held->id]);
    $expired = GuestCart::query()->sole();
    $other = GuestCart::query()->create(['token_hash' => hash('sha256', 'paying'), 'expires_at' => now()->subDay()]);
    Order::factory()->create(['user_id' => null, 'guest_cart_id' => $other->id, 'status' => OrderStatus::Incomplete]);
    $fresh = GuestCart::query()->create(['token_hash' => hash('sha256', 'fresh'), 'expires_at' => now()->addDay()]);
    $expired->update(['expires_at' => now()->subMinute()]);
    GuestOrderClaim::query()->create(['order_id' => Order::factory()->create()->id, 'email' => 'old@example.com', 'token_hash' => hash('sha256', 'old'), 'expires_at' => now()->subDays(90)]);

    $this->artisan('checkout:purge-expired-guest-bags')->assertSuccessful();

    expect(GuestCart::query()->pluck('id')->sort()->values()->all())->toBe(collect([$other->id, $fresh->id])->sort()->values()->all())
        ->and($held->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and(CartItem::query()->count())->toBe(0)
        ->and(GuestOrderClaim::query()->count())->toBe(0)
        ->and($paying->fresh()->status)->toBe(EditionPieceStatus::Available);
});

test('the link opens an account while general registration is paused', function () {
    ['order' => $order, 'url' => $url] = paidGuestOrder();
    CommerceSetting::current()->update(['registration_enabled' => false]);

    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->where('state', 'register'));
    $this->post($url, ['name' => 'Guest Buyer', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($order->fresh()->user_id)->toBe(User::query()->where('email', 'guest@example.com')->sole()->id);
});

test('a return started as a guest opens in the account after claiming', function () {
    ['order' => $order, 'url' => $url] = paidGuestOrder();
    $order->update([
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(3),
        'delivered_at' => now()->subDay(),
        'delivered_on' => now()->subDay()->toDateString(),
    ]);
    $return = app(ReturnService::class)->request($order->fresh(), null, null, null, true);

    $this->post($url, ['name' => 'Guest Buyer', 'gender' => 'mixed', 'password' => 'a-strong-Passw0rd!', 'password_confirmation' => 'a-strong-Passw0rd!']);

    $this->get(localized('member.returns.show', ['orderReturn' => $return->id]))->assertOk();
});
