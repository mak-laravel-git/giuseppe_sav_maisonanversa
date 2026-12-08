<?php

use App\Enums\HomeHeroMediaSlot;
use App\Enums\HomeHeroMediaType;
use App\Enums\RoleEnum;
use App\Models\StoryPage;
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

function storyMp4(string $codec = 'avc1'): UploadedFile
{
    return UploadedFile::fake()->createWithContent('story.mp4', Mp4Fixture::bytes($codec, true));
}

function uploadStoryMedia(string $slot, UploadedFile $file): TestResponse
{
    return test()
        ->actingAs(test()->admin)
        ->post(route('admin.story-page.media.store', ['locale' => 'nl', 'slot' => $slot]), ['file' => $file]);
}

/**
 * @param  array<string, mixed>  $columns
 */
function storyWithVideo(array $columns = []): StoryPage
{
    $page = StoryPage::current();
    $page->update([
        'hero_media_type' => HomeHeroMediaType::Video,
        'hero_video_desktop_mp4_path' => 'story-pages/desk.mp4',
        'hero_poster_desktop_path' => 'story-pages/desk.jpg',
        ...$columns,
    ]);

    return $page;
}

test('each slot stores into its own story hero column', function (HomeHeroMediaSlot $slot) {
    $file = match (true) {
        $slot->isMp4() => storyMp4(),
        $slot->isWebm() => UploadedFile::fake()->create('story.webm', 500, 'video/webm'),
        default => UploadedFile::fake()->image('poster.jpg'),
    };

    uploadStoryMedia($slot->value, $file)->assertSessionHasNoErrors()->assertRedirect();

    $path = StoryPage::current()->getAttribute('hero_'.$slot->column());

    expect($path)->toStartWith('story-pages/');
    Storage::disk('public')->assertExists($path);
})->with(HomeHeroMediaSlot::cases());

test('a video the browser cannot play is rejected', function () {
    uploadStoryMedia('desktop_mp4', storyMp4('hvc1'))->assertSessionHasErrors('file');

    expect(StoryPage::current()->hero_video_desktop_mp4_path)->toBeNull();
});

test('video cannot be switched on without the desktop video and thumbnail', function () {
    StoryPage::current()->update(['hero_video_desktop_mp4_path' => 'story-pages/desk.mp4']);

    $this->actingAs($this->admin)
        ->put(route('admin.story-page.update', ['locale' => 'nl']), [
            ...StoryPage::defaults(),
            'hero_media_type' => 'video',
        ])
        ->assertSessionHasErrors('hero_media_type');

    expect(StoryPage::current()->hero_media_type)->toBe(HomeHeroMediaType::Image);
});

test('a complete video can be switched on from every editor language', function (string $locale) {
    StoryPage::current()->update([
        'hero_video_desktop_mp4_path' => 'story-pages/desk.mp4',
        'hero_poster_desktop_path' => 'story-pages/desk.jpg',
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.story-page.update', ['locale' => $locale]), [
            ...StoryPage::defaults(),
            'hero_media_type' => 'video',
        ])
        ->assertSessionHasNoErrors();

    expect(StoryPage::current()->hero_media_type)->toBe(HomeHeroMediaType::Video);
})->with(['nl', 'en']);

test('a required file stays while the story video is live', function (string $slot) {
    storyWithVideo();

    $this->actingAs($this->admin)
        ->delete(route('admin.story-page.media.destroy', ['locale' => 'nl', 'slot' => $slot]))
        ->assertSessionHasErrors('file');

    expect(StoryPage::current()->heroMedia()->hasPlayableVideo())->toBeTrue();
})->with(['desktop_mp4', 'desktop_poster']);

test('removing a mobile video deletes the file', function () {
    Storage::disk('public')->put('story-pages/phone.mp4', 'video');
    storyWithVideo(['hero_video_mobile_mp4_path' => 'story-pages/phone.mp4']);

    $this->actingAs($this->admin)
        ->delete(route('admin.story-page.media.destroy', ['locale' => 'nl', 'slot' => 'mobile_mp4']))
        ->assertSessionHasNoErrors();

    expect(StoryPage::current()->hero_video_mobile_mp4_path)->toBeNull();
    Storage::disk('public')->assertMissing('story-pages/phone.mp4');
});

test('the story page has no video while the hero is a photograph', function () {
    storyWithVideo(['hero_media_type' => HomeHeroMediaType::Image]);

    $this->get('/nl/story')->assertInertia(fn (Assert $page) => $page->where('story.hero.video', null));
});

test('phones and desktops get their own video and thumbnail', function () {
    storyWithVideo([
        'hero_video_mobile_mp4_path' => 'story-pages/phone.mp4',
        'hero_poster_mobile_path' => 'story-pages/phone.jpg',
    ]);
    $url = fn (string $path) => Storage::disk('public')->url($path);

    $this->get('/nl/story')
        ->assertInertia(fn (Assert $page) => $page
            ->where('story.hero.video.desktop.mp4', $url('story-pages/desk.mp4'))
            ->where('story.hero.video.desktop.poster', $url('story-pages/desk.jpg'))
            ->where('story.hero.video.mobile.mp4', $url('story-pages/phone.mp4'))
            ->where('story.hero.video.mobile.poster', $url('story-pages/phone.jpg'))
        )
        ->assertSee(sprintf('href="%s" media="(max-width: 767.98px)"', $url('story-pages/phone.jpg')), false)
        ->assertSee(sprintf('href="%s" media="(min-width: 768px)"', $url('story-pages/desk.jpg')), false);
});

test('the editor receives the media type and every slot', function () {
    storyWithVideo();

    $this->actingAs($this->admin)
        ->get(route('admin.story-page.edit', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('page.hero_media_type', 'video')
            ->has('heroMedia', count(HomeHeroMediaSlot::cases()))
            ->where('heroMedia.desktop_mp4', Storage::disk('public')->url('story-pages/desk.mp4'))
            ->where('heroMedia.mobile_mp4', null)
        );
});

test('staff without heritage access cannot change the story media', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $staff = User::factory()->admin()->create();

    $this->actingAs($staff)
        ->post(route('admin.story-page.media.store', ['locale' => 'nl', 'slot' => 'desktop_mp4']), ['file' => storyMp4()])
        ->assertForbidden();

    $this->actingAs($staff)
        ->delete(route('admin.story-page.media.destroy', ['locale' => 'nl', 'slot' => 'desktop_mp4']))
        ->assertForbidden();
});
