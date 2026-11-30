<?php

use App\Enums\ClubStatus;
use App\Enums\RoleEnum;
use App\Enums\SessionSport;
use App\Models\Club;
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

/**
 * @return array<string, mixed>
 */
function clubDetails(): array
{
    return [
        'phone' => '+32 470 12 34 56',
        'email' => 'info@padelnoord.be',
        'instagram' => 'padelnoord',
        'number_of_courts' => 6,
        'notes' => 'Spoke to the manager.',
        'outreach_status' => 'Contacted',
    ];
}

test('a draft club is not offered to members', function () {
    $member = User::factory()->create();
    $draft = Club::factory()->create(['name' => 'Draft Padel', 'status' => ClubStatus::Draft]);

    $this->actingAs($member)
        ->get(route('community.clubs.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page->has('clubs.data', 0));

    $this->actingAs($member)
        ->get(route('community.clubs.show', ['locale' => 'nl', 'club' => $draft->id]))
        ->assertNotFound();

    $this->actingAs($member)
        ->getJson(route('community.clubs.search', ['locale' => 'nl', 'q' => 'Draft Padel']))
        ->assertJsonCount(0, 'clubs');

    $this->actingAs($member)
        ->post(route('community.sessions.store', ['locale' => 'nl']), ['club_id' => $draft->id])
        ->assertSessionHasErrors('club_id');
});

test('a draft club stays off the club corner page and the community map', function () {
    Club::factory()->cornerPage()->create(['status' => ClubStatus::Draft]);
    Club::factory()->publishedCorner()->create(['status' => ClubStatus::Draft]);

    $this->get(localized('maison.corner'))
        ->assertInertia(fn (Assert $page) => $page->has('clubs', 0));

    $this->actingAs(User::factory()->create())
        ->get(route('maison.community', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page->has('courts', 0));
});

test('members receive the website but no contact details or notes', function () {
    $member = User::factory()->create();
    $club = Club::factory()->create([...clubDetails(), 'website' => 'https://padelnoord.be']);

    $this->actingAs($member)
        ->get(route('community.clubs.show', ['locale' => 'nl', 'club' => $club->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('club.website', 'https://padelnoord.be')
            ->missingAll([
                'club.phone',
                'club.email',
                'club.instagram',
                'club.notes',
                'club.outreach_status',
            ])
        );

    $this->actingAs($member)
        ->get(route('community.clubs.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->missingAll(['clubs.data.0.phone', 'clubs.data.0.email'])
        );
});

test('a serialised club carries no contact details or notes', function () {
    $club = Club::factory()->create(clubDetails());

    expect($club->toArray())->not->toHaveKeys(['phone', 'email', 'instagram', 'notes', 'outreach_status']);
});

test('staff save the directory details and see them again while editing', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.clubs.store', ['locale' => 'nl']), [
            'name' => 'Padel Noord',
            'sports' => [SessionSport::Padel->value],
            'city' => 'Antwerpen',
            'status' => ClubStatus::Draft->value,
            ...clubDetails(),
        ])
        ->assertSessionHasNoErrors();

    $club = Club::query()->where('name', 'Padel Noord')->firstOrFail();

    expect($club->only(array_keys(clubDetails())))->toBe(clubDetails())
        ->and($club->approved_at)->toBeNull();

    foreach (['admin.clubs.edit', 'admin.clubs.show'] as $page) {
        $this->actingAs($this->admin)
            ->get(route($page, ['locale' => 'nl', 'club' => $club->id]))
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('club.email', 'info@padelnoord.be')
                ->where('club.phone', '+32 470 12 34 56')
                ->where('club.number_of_courts', 6)
                ->where('club.outreach_status', 'Contacted')
            );
    }
});

test('invalid directory details are rejected', function (string $field, mixed $value) {
    $club = Club::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.clubs.update', ['locale' => 'nl', 'club' => $club->id]), [
            'name' => $club->name,
            'sports' => [SessionSport::Padel->value],
            'city' => $club->city,
            'status' => ClubStatus::Approved->value,
            $field => $value,
        ])
        ->assertSessionHasErrors($field);
})->with([
    'email' => ['email', 'not-an-address'],
    'negative courts' => ['number_of_courts', -1],
    'too many courts' => ['number_of_courts', 201],
    'long instagram' => ['instagram', str_repeat('a', 101)],
]);

test('staff publish a draft club', function () {
    $club = Club::factory()->create(['status' => ClubStatus::Draft, 'approved_at' => null]);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.index', ['locale' => 'nl']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('draftCount', 1)
            ->where('pendingCount', 0)
        );

    $this->actingAs($this->admin)
        ->patch(route('admin.clubs.approve', ['locale' => 'nl', 'club' => $club->id]));

    expect($club->fresh()->status)->toBe(ClubStatus::Approved)
        ->and($club->fresh()->approved_by_id)->toBe($this->admin->id);
});

test('a merge without chosen sources keeps every detail of both clubs', function () {
    $duplicate = Club::factory()->create(clubDetails());
    $survivor = Club::factory()->create(['email' => 'keep@padelnoord.be']);

    $this->actingAs($this->admin)
        ->post(
            route('admin.clubs.merge', ['locale' => 'nl', 'club' => $duplicate->id]),
            clubMergeRequest($survivor),
        )
        ->assertSessionHasNoErrors();

    $survivor->refresh();

    expect($survivor->email)->toBe('keep@padelnoord.be')
        ->and($survivor->instagram)->toBe('padelnoord')
        ->and($survivor->number_of_courts)->toBe(6)
        ->and($survivor->notes)->toBe('Spoke to the manager.')
        ->and($survivor->outreach_status)->toBe('Contacted');
});

test('a merge takes the detail from the chosen club', function () {
    $duplicate = Club::factory()->create(['email' => 'new@padelnoord.be']);
    $survivor = Club::factory()->create(['email' => 'old@padelnoord.be']);

    $this->actingAs($this->admin)
        ->post(
            route('admin.clubs.merge', ['locale' => 'nl', 'club' => $duplicate->id]),
            clubMergeRequest($survivor, ['email' => 'duplicate']),
        )
        ->assertSessionHasNoErrors();

    expect($survivor->fresh()->email)->toBe('new@padelnoord.be');
});

/**
 * A merge as sent before the directory details existed, plus any chosen sources.
 *
 * @param  array<string, string>  $sources
 * @return array<string, mixed>
 */
function clubMergeRequest(Club $survivor, array $sources = []): array
{
    $fields = [
        'name', 'street', 'postal_code', 'city', 'country', 'lat', 'lng', 'website', 'phone', 'status',
        'corner_pipeline_status', 'corner_title', 'corner_body', 'corner_location', 'sort_order',
    ];

    return [
        'target_id' => $survivor->id,
        'sources' => [...array_fill_keys($fields, 'survivor'), ...$sources],
        'image_source' => 'survivor',
        'is_partner' => false,
        'is_session_venue' => true,
        'has_corner' => false,
        'corner_published' => false,
        'show_on_corner_page' => false,
        'sports' => [SessionSport::Padel->value],
    ];
}
