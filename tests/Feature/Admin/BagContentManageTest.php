<?php

use App\Enums\RoleEnum;
use App\Models\BagContent;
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

function bagContentPayload(array $nl = [], array $fr = []): array
{
    $empty = array_fill_keys(array_keys(BagContent::FIELDS), '');

    return ['contents' => ['nl' => [...$empty, ...$nl], 'en' => $empty, 'fr' => [...$empty, ...$fr]]];
}

test('the admin form starts from the house wording in every language', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.bag-texts.edit', ['locale' => 'nl']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/bag-content/edit')
            ->where('contents.en.title', 'Your bag')
            ->where('contents.nl.title', 'Je winkelmand')
            ->where('contents.fr.checkout_label', 'Commander')
            ->where('contents.nl.ritual_heading', 'Maak het ritueel compleet')
        );
});

test('each language keeps its own wording and empty fields fall back to the house wording', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.bag-texts.update', ['locale' => 'nl']), bagContentPayload(
            ['title' => 'Jouw tas', 'checkout_label' => 'Afrekenen'],
            ['title' => 'Votre sac'],
        ))
        ->assertRedirect();

    $this->get('/nl')->assertInertia(fn (Assert $page) => $page
        ->where('bagTexts.title', 'Jouw tas')
        ->where('bagTexts.checkout_label', 'Afrekenen')
        ->where('bagTexts.continue_label', 'Verder winkelen')
    );

    $this->get('/fr')->assertInertia(fn (Assert $page) => $page
        ->where('bagTexts.title', 'Votre sac')
        ->where('bagTexts.checkout_label', 'Commander')
    );

    $this->get('/en')->assertInertia(fn (Assert $page) => $page
        ->where('bagTexts.title', 'Your bag')
    );

    expect(BagContent::query()->count())->toBe(3)
        ->and(BagContent::query()->where('locale', 'en')->value('title'))->toBeNull();
});

test('a text longer than 255 characters is refused', function () {
    $this->actingAs($this->admin)
        ->put(route('admin.bag-texts.update', ['locale' => 'nl']), bagContentPayload(['title' => str_repeat('a', 256)]))
        ->assertSessionHasErrors('contents.nl.title');
});

test('only staff with the heritage permission can open or save the bag texts', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)
        ->get(route('admin.bag-texts.edit', ['locale' => 'nl']))
        ->assertForbidden();

    $this->actingAs($customer)
        ->put(route('admin.bag-texts.update', ['locale' => 'nl']), bagContentPayload(['title' => 'Nee']))
        ->assertForbidden();

    expect(BagContent::query()->count())->toBe(0);
});
