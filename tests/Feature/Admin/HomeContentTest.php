<?php

use App\Enums\RoleEnum;
use App\Jobs\TranslateModelJob;
use App\Models\HomeContent;
use App\Models\User;
use App\Support\HomeContentPresenter;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function homeContentPayload(array $overrides = []): array
{
    $page = HomeContent::current();
    $visibility = [];

    foreach (HomeContent::VISIBLE_COLUMNS as $column) {
        $visibility[$column] = true;
    }

    $shared = [];

    foreach (HomeContent::UNTRANSLATED_COLUMNS as $column) {
        $shared[$column] = (string) $page->getAttribute($column);
    }

    $contents = [
        'nl' => [],
        'en' => HomeContent::localeDefaults('en'),
        'fr' => HomeContent::localeDefaults('fr'),
    ];

    foreach (HomeContent::LOCALIZED_COLUMNS as $column) {
        $contents['nl'][$column] = (string) $page->getAttribute($column);
    }

    return [
        ...$visibility,
        'shared' => $shared,
        'contents' => $contents,
        'story_panel_remove_image' => false,
        'antwerp_remove_image' => false,
        ...$overrides,
    ];
}

test('heritage staff can open the home content editor with per-locale contents', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);

    $staff = User::factory()->admin()->create();
    $staff->givePermissionTo('heritage.view');

    $this->actingAs($staff)
        ->get(route('admin.home-content.edit', ['locale' => 'nl']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/home-content/edit')
            ->has('contents.nl')
            ->has('contents.en')
            ->has('contents.fr')
            ->has('shared.manifesto_line')
            ->has('visibility.intro_visible')
            ->has('images.story_panel_image_url')
            ->has('images.antwerp_image_url')
            ->has('sections')
            ->where('sections.2.label', 'Our story band')
            ->where('sections.3.label', 'Rooted in Antwerp')
            ->where('sections.4.label', 'Heritage product spotlight')
        );
});

test('the seeded home content renders on the homepage', function () {
    $this->get('/nl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('maison/home')
            ->where('homeContent.intro.eyebrow', 'Waarom we bestaan')
            ->where('homeContent.marquee.items.1', 'Maison Anversa')
            ->where('homeContent.manifesto.line', 'Every legacy begins with a first chapter.')
            ->where('homeContent.circle.titleBrand', 'Founding Circle')
            ->where('homeContent.product.titleLine1', 'De eerste.')
            ->where('homeContent.product.intro', 'De Founding Edition is beperkt tot 100 genummerde stuks en wordt nooit opnieuw gemaakt.')
            ->where('homeContent.product.ctaLabel', 'Ontdek het racket →')
            ->where('homeContent.product.features.0', 'Carbon frame')
        );
});

test('english and french homepage use manual home content translations', function () {
    $this->get('/en')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('homeContent.intro.eyebrow', 'Why we exist')
        ->where('homeContent.newsletter.titleLine2', 'Heritage Letter')
    );

    $this->get('/fr')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('homeContent.intro.eyebrow', 'Pourquoi nous existons')
        ->where('homeContent.newsletter.titleLine2', 'Heritage Letter')
    );
});

test('hiding a section removes it from the storefront payload', function () {
    HomeContent::current()->updateWithoutTranslating([
        'intro_visible' => false,
        'manifesto_visible' => false,
    ]);

    $payload = app(HomeContentPresenter::class)->toStorefront(HomeContent::current(), 'nl');

    expect($payload['intro'])->toBeNull()
        ->and($payload['manifesto'])->toBeNull()
        ->and($payload['story'])->not->toBeNull();
});

test('admin update saves all locales without queuing DeepL', function () {
    Bus::fake();

    $payload = homeContentPayload();
    $payload['contents']['nl']['intro_eyebrow'] = 'Waarom wij hier zijn';
    $payload['contents']['en']['intro_eyebrow'] = 'Why we are here';
    $payload['contents']['fr']['intro_eyebrow'] = 'Pourquoi nous sommes ici';
    $payload['intro_visible'] = false;

    $this->actingAs($this->admin)
        ->put(route('admin.home-content.update', ['locale' => 'nl']), $payload)
        ->assertRedirect();

    Bus::assertNotDispatched(TranslateModelJob::class);

    $page = HomeContent::current()->fresh()->load('translations');

    expect($page->intro_eyebrow)->toBe('Waarom wij hier zijn')
        ->and($page->intro_visible)->toBeFalse()
        ->and($page->translated('intro_eyebrow', 'en'))->toBe('Why we are here')
        ->and($page->translated('intro_eyebrow', 'fr'))->toBe('Pourquoi nous sommes ici')
        ->and($page->manifesto_line)->toBe('Every legacy begins with a first chapter.');
});

test('staff without heritage permission cannot open home content', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);

    $staff = User::factory()->admin()->create();

    $this->actingAs($staff)
        ->get(route('admin.home-content.edit', ['locale' => 'nl']))
        ->assertForbidden();
});

test('admin can upload and remove story panel and antwerp photographs', function () {
    Storage::fake('public');

    $payload = homeContentPayload([
        'story_panel_image' => UploadedFile::fake()->image('story-panel.jpg'),
        'antwerp_image' => UploadedFile::fake()->image('antwerp.jpg'),
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.update', ['locale' => 'nl']), [
            '_method' => 'PUT',
            ...$payload,
        ])
        ->assertRedirect();

    $page = HomeContent::current()->fresh();

    expect($page->story_panel_image_path)->not->toBeNull()
        ->and($page->antwerp_image_path)->not->toBeNull();

    Storage::disk('public')->assertExists($page->story_panel_image_path);
    Storage::disk('public')->assertExists($page->antwerp_image_path);

    $this->get('/nl')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->where('homeContent.story.panelImageUrl', fn ($url) => is_string($url) && $url !== '')
        ->where('homeContent.antwerp.imageUrl', fn ($url) => is_string($url) && $url !== '')
    );

    $this->actingAs($this->admin)
        ->post(route('admin.home-content.update', ['locale' => 'nl']), [
            '_method' => 'PUT',
            ...homeContentPayload([
                'story_panel_remove_image' => true,
                'antwerp_remove_image' => true,
            ]),
        ])
        ->assertRedirect();

    $page = HomeContent::current()->fresh();

    expect($page->story_panel_image_path)->toBeNull()
        ->and($page->antwerp_image_path)->toBeNull();

    $this->get('/nl')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->where('homeContent.story.panelImageUrl', null)
        ->where('homeContent.antwerp.imageUrl', null)
    );
});
