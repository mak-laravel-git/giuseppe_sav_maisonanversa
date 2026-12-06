<?php

use App\Enums\RoleEnum;
use App\Models\ContactPageContent;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

function contactPageContents(array $nl = []): array
{
    $empty = [
        'greeting_morning' => '',
        'greeting_afternoon' => '',
        'greeting_evening' => '',
        'bubble_text' => '',
        'direct_rows' => [],
    ];

    return ['contents' => ['nl' => [...$empty, ...$nl], 'en' => $empty, 'fr' => $empty]];
}

test('the admin form starts from the house defaults in every language', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.contact-page.edit', ['locale' => 'nl']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/contact-page/edit')
            ->where('contents.nl.greeting_evening', 'Goedenavond uit Antwerpen')
            ->where('contents.fr.greeting_morning', 'Bonjour d’Anvers')
            ->where('contents.en.direct_rows.0.value', 'hello@maisonanversa.com')
        );
});

test('saved copy is shown on the public contact page and empty fields fall back to the default', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.contact-page.update', ['locale' => 'nl']), contactPageContents([
            'greeting_morning' => 'Goeiemorgen vanuit het Huis',
            'direct_rows' => [
                ['label' => 'Algemeen', 'value' => 'info@maisonanversa.com'],
                ['label' => '', 'value' => 'wordt genegeerd'],
            ],
        ]))
        ->assertRedirect();

    $this->get('/nl/contact')->assertInertia(fn (Assert $page) => $page
        ->where('bureau.greeting.morning', 'Goeiemorgen vanuit het Huis')
        ->where('bureau.greeting.evening', 'Goedenavond uit Antwerpen')
        ->has('bureau.direct', 1)
        ->where('bureau.direct.0.value', 'info@maisonanversa.com')
    );

    expect(ContactPageContent::query()->count())->toBe(3);
});

test('direct rows are capped at eight', function () {
    $rows = array_fill(0, 9, ['label' => 'A', 'value' => 'B']);

    $this->actingAs($this->admin)
        ->put(route('admin.contact-page.update', ['locale' => 'nl']), contactPageContents(['direct_rows' => $rows]))
        ->assertSessionHasErrors('contents.nl.direct_rows');
});
