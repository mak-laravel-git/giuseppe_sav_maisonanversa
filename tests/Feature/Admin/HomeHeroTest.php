<?php

use App\Enums\HomeHeroAction;
use App\Enums\RoleEnum;
use App\Jobs\TranslateModelJob;
use App\Models\HomeHero;
use App\Models\Product;
use App\Models\User;
use App\Support\HomeHeroPresenter;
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

test('heritage staff can open the home hero editor with per-locale contents', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);

    $staff = User::factory()->admin()->create();
    $staff->givePermissionTo('heritage.view');

    $this->actingAs($staff)
        ->get(route('admin.home-hero.edit', ['locale' => 'nl']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/home-hero/edit')
            ->where('hero.title', 'Maison')
            ->has('contents.nl')
            ->has('contents.en')
            ->has('contents.fr')
            ->has('actions', count(HomeHeroAction::cases()))
            ->has('pages', count(HomeHeroPresenter::PAGES))
            ->where('actions', function ($actions) {
                $values = collect($actions)->pluck('value');

                return $values->contains('founding_circle')
                    && $values->contains('register_founding_circle')
                    && $values->contains('community')
                    && $values->contains('club_corner')
                    && $values->contains('journal');
            })
        );
});

test('the seeded hero renders on the homepage', function () {
    $this->get('/nl')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('maison/home')
            ->where('hero.eyebrow', 'Antwerpen, België — Founding Edition 2026')
            ->where('hero.title', 'Maison')
            ->where('hero.titleAccent', 'Anversa')
            ->where('hero.tagline', 'European Heritage Sports & Lifestyle House')
            ->where('hero.showCounter', true)
            ->where('hero.counterLines.0', 'Nummers nog')
            ->where('hero.counterLines.1', 'beschikbaar')
            ->where('hero.imageUrl', null)
            ->has('hero.buttons', 3)
            ->where('hero.buttons.0.label', 'Ontdek Heritage Nº 001 →')
            ->where('hero.buttons.0.kind', 'link')
            ->where('hero.buttons.0.href', route('maison.products.show', [
                'locale' => 'nl',
                'product' => Product::FOUNDING_SLUG,
            ]))
            ->where('hero.buttons.1.href', route('maison.house', ['locale' => 'nl']))
            ->where('hero.buttons.2.kind', 'newsletter')
            ->where('hero.buttons.2.href', null)
        );
});

test('english homepage localizes dutch source copy when en translation rows are missing', function () {
    HomeHero::current()->updateWithoutTranslating([
        'eyebrow' => 'Antwerpen, België — Founding Edition 2026',
        'counter_line_one' => 'Nummers nog',
        'counter_line_two' => 'beschikbaar',
        'primary_label' => 'Ontdek Heritage Nº 001 →',
        'secondary_label' => 'Betreed het Huis',
        'tertiary_label' => 'Heritage Letter',
    ]);
    HomeHero::current()->translations()->where('locale', 'en')->delete();

    $this->get('/en')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('hero.eyebrow', 'Antwerp, Belgium — Founding Edition 2026')
            ->where('hero.counterLines.0', 'Numbers still')
            ->where('hero.counterLines.1', 'available')
            ->where('hero.buttons.0.label', 'Discover Heritage Nº 001 →')
            ->where('hero.buttons.1.label', 'Enter the House')
            ->where('hero.tagline', 'European Heritage Sports & Lifestyle House')
        );
});

test('the home hero editor suggests distinct en and fr copy from dutch source', function () {
    HomeHero::current()->updateWithoutTranslating([
        'eyebrow' => 'Antwerpen, België — Founding Edition 2026',
        'primary_label' => 'Ontdek Heritage Nº 001 →',
        'secondary_label' => 'Betreed het Huis',
        'tertiary_label' => 'Heritage Letter',
        'counter_line_one' => 'Nummers nog',
        'counter_line_two' => 'beschikbaar',
    ]);
    HomeHero::current()->translations()->whereIn('locale', ['en', 'fr'])->delete();

    $this->actingAs($this->admin)
        ->get(route('admin.home-hero.edit', ['locale' => 'en']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('contents.nl.eyebrow', 'Antwerpen, België — Founding Edition 2026')
            ->where('contents.en.eyebrow', 'Antwerp, Belgium — Founding Edition 2026')
            ->where('contents.fr.eyebrow', 'Anvers, Belgique — Founding Edition 2026')
            ->where('contents.nl.primary_label', 'Ontdek Heritage Nº 001 →')
            ->where('contents.en.primary_label', 'Discover Heritage Nº 001 →')
            ->where('contents.fr.primary_label', 'Découvrir Heritage Nº 001 →')
        );
});

test('the hero tagline always uses the source column, never a locale translation', function () {
    $hero = HomeHero::current();
    $hero->updateWithoutTranslating([
        'tagline' => 'European Heritage Sports & Lifestyle House',
    ]);

    $hero->translations()->create([
        'locale' => 'en',
        'column' => 'tagline',
        'value' => 'European Heritage Sports and Lifestyle House · Built to last for generations.',
        'source_hash' => $hero->translationSourceHash('tagline'),
    ]);

    $hero->translations()->create([
        'locale' => 'fr',
        'column' => 'tagline',
        'value' => 'European Heritage Sports and Lifestyle House · Construit pour durer plusieurs générations.',
        'source_hash' => $hero->translationSourceHash('tagline'),
    ]);

    foreach (['nl', 'en', 'fr'] as $locale) {
        $this->get("/{$locale}")->assertInertia(fn (Assert $page) => $page
            ->where('hero.tagline', 'European Heritage Sports & Lifestyle House')
        );
    }
});

test('admin update saves all locales without queuing DeepL', function () {
    Storage::fake('public');
    Bus::fake();

    $this->actingAs($this->admin)
        ->post(route('admin.home-hero.update', ['locale' => 'nl']), [
            '_method' => 'PUT',
            ...homeHeroPayload([
                'contents' => [
                    'nl' => [
                        'eyebrow' => 'Antwerpen, het huis',
                        'counter_line_one' => 'Nummers nog',
                        'counter_line_two' => 'beschikbaar',
                        'primary_label' => 'Ontdek →',
                        'secondary_label' => 'Het Huis',
                        'tertiary_label' => 'Heritage Letter',
                    ],
                    'en' => [
                        'eyebrow' => 'Antwerp, the house',
                        'counter_line_one' => 'Numbers still',
                        'counter_line_two' => 'available',
                        'primary_label' => 'Discover →',
                        'secondary_label' => 'The House',
                        'tertiary_label' => 'Heritage Letter',
                    ],
                    'fr' => [
                        'eyebrow' => 'Anvers, la maison',
                        'counter_line_one' => 'Numéros encore',
                        'counter_line_two' => 'disponibles',
                        'primary_label' => 'Découvrir →',
                        'secondary_label' => 'La Maison',
                        'tertiary_label' => 'Heritage Letter',
                    ],
                ],
                'primary_action' => HomeHeroAction::External->value,
                'primary_target' => 'https://maisonanversa.com/atelier',
                'image' => UploadedFile::fake()->image('hero.jpg'),
            ]),
        ])
        ->assertRedirect();

    Bus::assertNotDispatched(TranslateModelJob::class);

    $hero = HomeHero::current()->fresh()->load('translations');

    expect($hero->eyebrow)->toBe('Antwerpen, het huis')
        ->and($hero->primary_label)->toBe('Ontdek →')
        ->and($hero->primary_action)->toBe(HomeHeroAction::External)
        ->and($hero->image_path)->toStartWith('home-heroes/')
        ->and($hero->translated('eyebrow', 'en'))->toBe('Antwerp, the house')
        ->and($hero->translated('primary_label', 'en'))->toBe('Discover →')
        ->and($hero->translated('eyebrow', 'fr'))->toBe('Anvers, la maison');

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('hero.eyebrow', 'Antwerpen, het huis')
        ->where('hero.buttons.0.label', 'Ontdek →')
        ->where('hero.buttons.0.href', 'https://maisonanversa.com/atelier')
        ->where('hero.imageUrl', fn ($url) => is_string($url) && str_contains($url, 'home-heroes/'))
    );

    $this->get('/en')->assertInertia(fn (Assert $page) => $page
        ->where('hero.eyebrow', 'Antwerp, the house')
        ->where('hero.buttons.0.label', 'Discover →')
        ->where('hero.buttons.0.href', 'https://maisonanversa.com/atelier')
    );
});

test('an unknown action and an insecure external url are rejected', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.home-hero.edit', ['locale' => 'nl']))
        ->put(route('admin.home-hero.update', ['locale' => 'nl']), homeHeroPayload([
            'primary_action' => 'teleport',
            'tertiary_action' => HomeHeroAction::External->value,
            'tertiary_target' => 'http://example.com',
        ]))
        ->assertRedirect(route('admin.home-hero.edit', ['locale' => 'nl']))
        ->assertSessionHasErrors(['primary_action', 'tertiary_target']);

    expect(HomeHero::current()->primary_action)->toBe(HomeHeroAction::FoundingProduct);
});

test('founding circle, community, and register destinations resolve to maison routes', function () {
    HomeHero::current()->updateWithoutTranslating([
        'primary_action' => HomeHeroAction::FoundingCircle,
        'primary_label' => 'Founding Circle',
        'primary_target' => null,
        'secondary_action' => HomeHeroAction::Community,
        'secondary_label' => 'Gemeenschap',
        'secondary_target' => null,
        'tertiary_action' => HomeHeroAction::RegisterFoundingCircle,
        'tertiary_label' => 'Registreer',
        'tertiary_target' => null,
    ]);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->has('hero.buttons', 3)
        ->where('hero.buttons.0.href', route('maison.circle', ['locale' => 'nl']))
        ->where('hero.buttons.1.href', route('maison.community', ['locale' => 'nl']))
        ->where('hero.buttons.2.href', route('maison.register', ['locale' => 'nl']))
    );
});

test('a newsletter button opens the letter modal without a href', function () {
    HomeHero::current()->updateWithoutTranslating([
        'primary_action' => HomeHeroAction::Newsletter,
        'primary_label' => 'Heritage Letter',
        'primary_target' => null,
    ]);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('hero.buttons.0.kind', 'newsletter')
        ->where('hero.buttons.0.href', null)
        ->where('hero.buttons.0.label', 'Heritage Letter')
    );
});

test('the homepage wordmark stays the stored spelling in english', function () {
    $hero = HomeHero::current();
    $hero->translations()->create([
        'locale' => 'en',
        'column' => 'title',
        'value' => 'House',
        'source_hash' => $hero->translationSourceHash('title'),
    ]);
    $hero->translations()->create([
        'locale' => 'en',
        'column' => 'title_accent',
        'value' => 'Antwerp',
        'source_hash' => $hero->translationSourceHash('title_accent'),
    ]);

    $hero = app(HomeHeroPresenter::class)->toStorefront($hero->fresh(), 'en');

    expect($hero['title'])->toBe('Maison')
        ->and($hero['titleAccent'])->toBe('Anversa');
});

test('a hidden button slot is omitted from the homepage', function () {
    HomeHero::current()->updateWithoutTranslating([
        'secondary_action' => HomeHeroAction::Hidden,
        'secondary_label' => 'Enter the House',
    ]);

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->has('hero.buttons', 2)
        ->where('hero.buttons', function ($buttons) {
            $labels = collect($buttons)->pluck('label');

            return $labels->doesntContain('Betreed het Huis')
                && $labels->doesntContain('Enter the House')
                && $labels->contains('Ontdek Heritage Nº 001 →')
                && $labels->contains('Heritage Letter');
        })
    );
});

test('english home hero buttons fall back through lang files when translation rows are missing', function () {
    HomeHero::current()->updateWithoutTranslating([
        'primary_label' => 'Discover Heritage Nº 001 →',
        'secondary_label' => 'Enter the House',
        'tertiary_label' => 'Heritage Letter',
    ]);

    $this->get('/en')->assertInertia(fn (Assert $page) => $page
        ->where('hero.buttons', function ($buttons) {
            $labels = collect($buttons)->pluck('label');

            return $labels->contains('Discover Heritage Nº 001 →')
                && $labels->contains('Enter the House')
                && $labels->doesntContain('Ontdek Heritage Nº 001 →')
                && $labels->doesntContain('Betreed het Huis');
        })
    );
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function homeHeroPayload(array $overrides = []): array
{
    $hero = HomeHero::current()->load('translations');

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

    return [
        'title' => $hero->title,
        'title_accent' => $hero->title_accent,
        'tagline' => $hero->tagline,
        'show_counter' => $hero->show_counter,
        'primary_action' => $hero->primary_action->value,
        'primary_target' => $hero->primary_target,
        'secondary_action' => $hero->secondary_action->value,
        'secondary_target' => $hero->secondary_target,
        'tertiary_action' => $hero->tertiary_action->value,
        'tertiary_target' => $hero->tertiary_target,
        'contents' => $contents,
        ...$overrides,
    ];
}
