<?php

use App\Enums\ClubStatus;
use App\Enums\RoleEnum;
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
 * @param  array<string, mixed>  $attributes
 */
function draftClub(array $attributes = []): Club
{
    return Club::factory()->create(['status' => ClubStatus::Draft, 'approved_at' => null, ...$attributes]);
}

test('staff publish the selected drafts only', function () {
    $chosen = draftClub();
    $other = draftClub();
    $pending = Club::factory()->pending()->create();

    $this->actingAs($this->admin)
        ->patch(route('admin.clubs.bulk-publish', ['locale' => 'nl']), ['ids' => [$chosen->id, $pending->id]])
        ->assertSessionHasNoErrors();

    expect($chosen->fresh()->status)->toBe(ClubStatus::Approved)
        ->and($chosen->fresh()->approved_by_id)->toBe($this->admin->id)
        ->and($chosen->fresh()->approved_at)->not->toBeNull()
        ->and($other->fresh()->status)->toBe(ClubStatus::Draft)
        ->and($pending->fresh()->status)->toBe(ClubStatus::Pending);
});

test('publishing all drafts follows the filters of the list', function () {
    $gent = draftClub(['name' => 'Padel Gent', 'city' => 'Gent', 'has_corner' => true]);
    $plain = draftClub(['name' => 'Padel Plain', 'city' => 'Gent']);
    $leuven = draftClub(['name' => 'Padel Leuven', 'city' => 'Leuven', 'has_corner' => true]);
    $pending = Club::factory()->pending()->create(['city' => 'Gent', 'has_corner' => true]);

    $this->actingAs($this->admin)
        ->patch(route('admin.clubs.bulk-publish', ['locale' => 'nl']), [
            'all' => true,
            'search' => 'Padel',
            'city' => 'Gent',
            'flag' => 'corner',
        ])
        ->assertSessionHasNoErrors();

    expect($gent->fresh()->status)->toBe(ClubStatus::Approved)
        ->and($plain->fresh()->status)->toBe(ClubStatus::Draft)
        ->and($leuven->fresh()->status)->toBe(ClubStatus::Draft)
        ->and($pending->fresh()->status)->toBe(ClubStatus::Pending);
});

test('bulk publishing needs a choice', function (array $payload) {
    $club = draftClub();

    $this->actingAs($this->admin)
        ->patch(route('admin.clubs.bulk-publish', ['locale' => 'nl']), $payload)
        ->assertSessionHasErrors();

    expect($club->fresh()->status)->toBe(ClubStatus::Draft);
})->with([
    'nothing sent' => [[]],
    'empty selection' => [['ids' => []]],
    'unknown filter' => [['all' => true, 'flag' => 'everything']],
]);

test('staff without club access cannot publish', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);
    $club = draftClub();

    $this->actingAs(User::factory()->admin()->create())
        ->patch(route('admin.clubs.bulk-publish', ['locale' => 'nl']), ['ids' => [$club->id]])
        ->assertForbidden();

    expect($club->fresh()->status)->toBe(ClubStatus::Draft);
});

test('the list counts the drafts it can publish', function (array $query, int $count) {
    draftClub(['city' => 'Gent']);
    draftClub(['city' => 'Leuven']);
    Club::factory()->create(['city' => 'Gent']);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.index', ['locale' => 'nl', ...$query]))
        ->assertInertia(fn (Assert $page) => $page->where('publishableCount', $count));
})->with([
    'no filter' => [[], 2],
    'one city' => [['city' => 'Gent'], 1],
    'drafts shown' => [['status' => 'draft'], 2],
    'drafts hidden' => [['status' => 'approved'], 0],
]);

test('the club page loads merge candidates only when the dialog asks', function () {
    $club = Club::factory()->create(['name' => 'Padel Noord']);
    Club::factory()->count(27)->create();
    Club::factory()->create(['name' => 'Zebra Tennis']);

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.show', ['locale' => 'nl', 'club' => $club->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hasMergeCandidates', true)
            ->missing('mergeCandidates')
            ->reloadOnly('mergeCandidates', fn (Assert $reload) => $reload
                ->has('mergeCandidates', 25)
            )
        );

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.show', ['locale' => 'nl', 'club' => $club->id, 'merge_search' => 'Zebra']))
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('mergeCandidates', fn (Assert $reload) => $reload
                ->has('mergeCandidates', 1)
                ->where('mergeCandidates.0.name', 'Zebra Tennis')
            )
        );
});

test('a single club has nothing to merge with', function () {
    $club = Club::factory()->create();

    $this->actingAs($this->admin)
        ->get(route('admin.clubs.show', ['locale' => 'nl', 'club' => $club->id]))
        ->assertInertia(fn (Assert $page) => $page->where('hasMergeCandidates', false));
});
