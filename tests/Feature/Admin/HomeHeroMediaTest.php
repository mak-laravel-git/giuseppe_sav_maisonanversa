<?php

use App\Enums\HomeHeroMediaSlot;
use App\Enums\HomeHeroMediaType;
use App\Enums\RoleEnum;
use App\Models\HomeHero;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\Mp4Fixture;

beforeEach(function () {
    Storage::fake('public');
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

function heroMp4(string $codec = 'avc1', bool $fastStart = true): UploadedFile
{
    return UploadedFile::fake()->createWithContent('hero.mp4', Mp4Fixture::bytes($codec, $fastStart));
}

function uploadHeroMedia(string $slot, UploadedFile $file): TestResponse
{
    return test()
        ->actingAs(test()->admin)
        ->from(route('admin.home-hero.edit', ['locale' => 'nl']))
        ->post(route('admin.home-hero.media.store', ['locale' => 'nl', 'slot' => $slot]), ['file' => $file]);
}

/**
 * @param  array<string, string|null>  $paths
 */
function heroInVideoMode(array $paths = []): HomeHero
{
    $hero = HomeHero::current();
    $hero->update([
        'media_type' => HomeHeroMediaType::Video,
        'video_desktop_mp4_path' => 'home-heroes/desk.mp4',
        'poster_desktop_path' => 'home-heroes/desk.jpg',
        ...$paths,
    ]);

    return $hero;
}

test('an H.264 video is stored with an mp4 extension', function () {
    uploadHeroMedia('desktop_mp4', heroMp4())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $path = HomeHero::current()->video_desktop_mp4_path;

    expect($path)->toStartWith('home-heroes/')->toEndWith('.mp4')
        ->and(HomeHero::current()->media_type)->toBe(HomeHeroMediaType::Image);
    Storage::disk('public')->assertExists($path);
});

test('each slot stores into its own column', function (HomeHeroMediaSlot $slot) {
    $file = match (true) {
        $slot->isMp4() => heroMp4(),
        $slot->isWebm() => UploadedFile::fake()->create('hero.webm', 500, 'video/webm'),
        default => UploadedFile::fake()->image('poster.jpg'),
    };

    uploadHeroMedia($slot->value, $file)->assertSessionHasNoErrors();

    Storage::disk('public')->assertExists(HomeHero::current()->getAttribute($slot->column()));
})->with(HomeHeroMediaSlot::cases());

test('an unplayable or oversized upload is rejected', function (string $slot, Closure $file) {
    uploadHeroMedia($slot, $file())->assertSessionHasErrors('file');

    expect(HomeHero::current()->getAttribute(HomeHeroMediaSlot::from($slot)->column()))->toBeNull()
        ->and(Storage::disk('public')->allFiles('home-heroes'))->toBe([]);
})->with([
    'HEVC video' => ['desktop_mp4', fn () => heroMp4('hvc1')],
    'text named mp4' => ['desktop_mp4', fn () => UploadedFile::fake()->createWithContent('hero.mp4', 'not a video')],
    'image in the video slot' => ['desktop_mp4', fn () => UploadedFile::fake()->image('hero.jpg')],
    'video over 30 MB' => ['mobile_mp4', fn () => UploadedFile::fake()->create('hero.mp4', 30721, 'video/mp4')],
    'mp4 in the webm slot' => ['desktop_webm', fn () => heroMp4()],
    'video in the poster slot' => ['desktop_poster', fn () => heroMp4()],
    'poster over 8 MB' => ['desktop_poster', fn () => UploadedFile::fake()->image('poster.jpg')->size(8193)],
]);

test('a wrong video is explained without technical type names', function (string $slot, string $message) {
    uploadHeroMedia($slot, UploadedFile::fake()->image('hero.jpg'))
        ->assertSessionHasErrors(['file' => $message]);
})->with([
    'mp4' => ['desktop_mp4', 'Deze video is geen H.264-MP4. Exporteer hem als MP4 (H.264) en upload hem opnieuw.'],
    'webm' => ['mobile_webm', 'Dit is geen WebM-video.'],
]);

test('an unknown slot does not exist', function () {
    uploadHeroMedia('tablet_mp4', heroMp4())->assertNotFound();
});

test('a video that starts slowly is saved with a warning', function () {
    uploadHeroMedia('desktop_mp4', heroMp4(fastStart: false))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'warning');

    expect(HomeHero::current()->video_desktop_mp4_path)->not->toBeNull();
});

test('replacing a video removes the old file and the old webm', function () {
    Storage::disk('public')->put('home-heroes/old.mp4', 'old');
    Storage::disk('public')->put('home-heroes/old.webm', 'old');
    HomeHero::current()->update([
        'video_desktop_mp4_path' => 'home-heroes/old.mp4',
        'video_desktop_webm_path' => 'home-heroes/old.webm',
    ]);

    uploadHeroMedia('desktop_mp4', heroMp4())->assertInertiaFlash('toast.type', 'warning');

    expect(HomeHero::current()->video_desktop_webm_path)->toBeNull()
        ->and(HomeHero::current()->video_desktop_mp4_path)->not->toBe('home-heroes/old.mp4');
    Storage::disk('public')->assertMissing(['home-heroes/old.mp4', 'home-heroes/old.webm']);
});

test('the first video keeps a webm that was uploaded before it', function () {
    Storage::disk('public')->put('home-heroes/first.webm', 'webm');
    HomeHero::current()->update(['video_desktop_webm_path' => 'home-heroes/first.webm']);

    uploadHeroMedia('desktop_mp4', heroMp4());

    expect(HomeHero::current()->video_desktop_webm_path)->toBe('home-heroes/first.webm');
    Storage::disk('public')->assertExists('home-heroes/first.webm');
});

test('removing a file clears the column and deletes the file', function () {
    Storage::disk('public')->put('home-heroes/mobile.mp4', 'video');
    HomeHero::current()->update(['video_mobile_mp4_path' => 'home-heroes/mobile.mp4']);

    $this->actingAs($this->admin)
        ->delete(route('admin.home-hero.media.destroy', ['locale' => 'nl', 'slot' => 'mobile_mp4']))
        ->assertSessionHasNoErrors();

    expect(HomeHero::current()->video_mobile_mp4_path)->toBeNull();
    Storage::disk('public')->assertMissing('home-heroes/mobile.mp4');
});

test('a required file stays while the video background is live', function (string $slot) {
    $hero = heroInVideoMode();

    $this->actingAs($this->admin)
        ->delete(route('admin.home-hero.media.destroy', ['locale' => 'nl', 'slot' => $slot]))
        ->assertSessionHasErrors('file');

    expect($hero->fresh()->hasPlayableVideo())->toBeTrue();
})->with(['desktop_mp4', 'desktop_poster']);

test('video cannot be switched on without the desktop video and poster', function (array $paths) {
    HomeHero::current()->update($paths);

    $this->actingAs($this->admin)
        ->put(
            route('admin.home-hero.update', ['locale' => 'nl']),
            homeHeroMediaPayload(['media_type' => 'video']),
        )
        ->assertSessionHasErrors('media_type');

    expect(HomeHero::current()->media_type)->toBe(HomeHeroMediaType::Image);
})->with([
    'nothing uploaded' => [[]],
    'video only' => [['video_desktop_mp4_path' => 'home-heroes/desk.mp4']],
    'poster only' => [['poster_desktop_path' => 'home-heroes/desk.jpg']],
]);

test('a complete video can be switched on', function () {
    HomeHero::current()->update([
        'video_desktop_mp4_path' => 'home-heroes/desk.mp4',
        'poster_desktop_path' => 'home-heroes/desk.jpg',
    ]);

    $this->actingAs($this->admin)
        ->put(
            route('admin.home-hero.update', ['locale' => 'nl']),
            homeHeroMediaPayload(['media_type' => 'video']),
        )
        ->assertSessionHasNoErrors();

    expect(HomeHero::current()->media_type)->toBe(HomeHeroMediaType::Video);
});

test('the homepage has no video while the background is an image', function () {
    HomeHero::current()->update([
        'video_desktop_mp4_path' => 'home-heroes/desk.mp4',
        'poster_desktop_path' => 'home-heroes/desk.jpg',
    ]);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page->where('hero.video', null));
});

test('phones borrow the desktop video and poster when they have none', function () {
    heroInVideoMode(['video_desktop_webm_path' => 'home-heroes/desk.webm']);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('hero.video.desktop.mp4', Storage::disk('public')->url('home-heroes/desk.mp4'))
        ->where('hero.video.mobile.mp4', Storage::disk('public')->url('home-heroes/desk.mp4'))
        ->where('hero.video.mobile.webm', Storage::disk('public')->url('home-heroes/desk.webm'))
        ->where('hero.video.mobile.poster', Storage::disk('public')->url('home-heroes/desk.jpg'))
    );
});

test('phones get their own video without the desktop webm', function () {
    heroInVideoMode([
        'video_desktop_webm_path' => 'home-heroes/desk.webm',
        'video_mobile_mp4_path' => 'home-heroes/phone.mp4',
    ]);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('hero.video.mobile.mp4', Storage::disk('public')->url('home-heroes/phone.mp4'))
        ->where('hero.video.mobile.webm', null)
        ->where('hero.video.mobile.poster', Storage::disk('public')->url('home-heroes/desk.jpg'))
    );
});

test('a phone poster is used even without a phone video', function () {
    heroInVideoMode(['poster_mobile_path' => 'home-heroes/phone.jpg']);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('hero.video.mobile.mp4', Storage::disk('public')->url('home-heroes/desk.mp4'))
        ->where('hero.video.mobile.poster', Storage::disk('public')->url('home-heroes/phone.jpg'))
    );
});

test('the first response preloads the video thumbnail for each orientation', function () {
    heroInVideoMode(['poster_mobile_path' => 'home-heroes/phone.jpg']);
    $preload = fn (string $path, string $orientation) => sprintf(
        '<link rel="preload" as="image" href="%s" media="(orientation: %s)"',
        Storage::disk('public')->url($path),
        $orientation,
    );

    $this->get('/nl')
        ->assertSee($preload('home-heroes/desk.jpg', 'landscape'), false)
        ->assertSee($preload('home-heroes/phone.jpg', 'portrait'), false)
        ->assertDontSee('as="video"', false);
});

test('the first response preloads the photograph and no thumbnail while the background is an image', function () {
    HomeHero::current()->update([
        'image_path' => 'home-heroes/mansion.jpg',
        'poster_desktop_path' => 'home-heroes/desk.jpg',
    ]);

    $this->get('/nl')
        ->assertSee(sprintf('<link rel="preload" as="image" href="%s"', Storage::disk('public')->url('home-heroes/mansion.jpg')), false)
        ->assertDontSee('(orientation:', false);
});

test('the editor receives the background type and every media slot', function () {
    heroInVideoMode();

    $this->actingAs($this->admin)
        ->get(route('admin.home-hero.edit', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero.media_type', 'video')
            ->has('hero.media', count(HomeHeroMediaSlot::cases()))
            ->where('hero.media.desktop_mp4', Storage::disk('public')->url('home-heroes/desk.mp4'))
            ->where('hero.media.mobile_mp4', null)
        );
});

test('staff without heritage access cannot change the hero media', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $staff = User::factory()->admin()->create();

    $this->actingAs($staff)
        ->post(route('admin.home-hero.media.store', ['locale' => 'nl', 'slot' => 'desktop_mp4']), ['file' => heroMp4()])
        ->assertForbidden();

    $this->actingAs($staff)
        ->delete(route('admin.home-hero.media.destroy', ['locale' => 'nl', 'slot' => 'desktop_mp4']))
        ->assertForbidden();
});

test('the content security policy allows local and preview video', function () {
    expect((string) $this->get('/nl')->headers->get('Content-Security-Policy'))
        ->toContain("media-src 'self' blob:");
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function homeHeroMediaPayload(array $overrides = []): array
{
    $hero = HomeHero::current()->loadMissing('translations');
    $contents = [
        'nl' => [],
        'en' => [],
        'fr' => [],
    ];

    foreach (['nl', 'en', 'fr'] as $locale) {
        foreach (HomeHero::LOCALIZED_COLUMNS as $column) {
            $contents[$locale][$column] = $hero->translated($column, $locale);
        }
    }

    $payload = [
        'show_counter' => $hero->show_counter,
        'title' => $hero->title,
        'title_accent' => $hero->title_accent,
        'tagline' => $hero->tagline,
        'contents' => $contents,
    ];

    foreach (HomeHero::SLOTS as $slot) {
        $payload["{$slot}_action"] = $hero->{"{$slot}_action"}->value;
        $payload["{$slot}_target"] = $hero->getAttribute("{$slot}_target");
    }

    return [...$payload, ...$overrides];
}
