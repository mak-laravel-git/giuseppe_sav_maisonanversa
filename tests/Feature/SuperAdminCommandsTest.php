<?php

use App\Enums\EditionPieceStatus;
use App\Enums\RoleEnum;
use App\Enums\UserType;
use App\Models\CommunityPost;
use App\Models\CommunitySession;
use App\Models\CommunitySessionParticipant;
use App\Models\CommunitySessionScore;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\Product;
use App\Models\User;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('public');
});

function superAdminAccount(array $attributes = []): User
{
    Role::findOrCreate(RoleEnum::SUPER_ADMIN->value, 'web');

    $user = User::factory()->create($attributes);
    $user->assignRole(RoleEnum::SUPER_ADMIN->value);
    $user->syncTypeFromRoles();

    return $user;
}

function superAdminCreateQuestion(string $email): string
{
    $database = DB::connection()->getDatabaseName();

    return "Create super admin {$email} in database \"{$database}\"?";
}

function superAdminDeleteQuestion(User $user): string
{
    $database = DB::connection()->getDatabaseName();

    return "This permanently deletes {$user->email} from database \"{$database}\". Type the email to continue";
}

it('creates a verified super admin who can open the admin dashboard', function () {
    config(['maison.admin_type_grants_all_permissions' => false]);

    $this->artisan('maison:create-super-admin')
        ->expectsQuestion('Full name', 'Temporary Admin')
        ->expectsQuestion('Email', 'Temp.Admin@Example.com')
        ->expectsQuestion('Password (input is hidden)', 'Temp-Secret-2026!')
        ->expectsQuestion('Repeat the password', 'Temp-Secret-2026!')
        ->expectsConfirmation(superAdminCreateQuestion('temp.admin@example.com'), 'yes')
        ->assertSuccessful();

    $user = User::query()->where('email', 'temp.admin@example.com')->sole();

    expect($user->isSuperAdmin())->toBeTrue()
        ->and($user->type)->toBe(UserType::Admin)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and(Hash::check('Temp-Secret-2026!', $user->password))->toBeTrue();

    $this->post(route('login.store'), ['email' => 'temp.admin@example.com', 'password' => 'Temp-Secret-2026!'])
        ->assertSessionHasNoErrors();

    $this->assertAuthenticatedAs($user);
    $this->get(localized('admin.dashboard'))->assertOk();
});

it('refuses an email that already has an account', function () {
    $existing = User::factory()->create(['email' => 'taken@example.com']);

    $this->artisan('maison:create-super-admin', ['--name' => 'Temporary Admin', '--email' => 'Taken@Example.com'])
        ->assertFailed();

    expect(User::query()->count())->toBe(1)
        ->and($existing->fresh()->roles)->toBeEmpty();
});

it('refuses an unusable password', function (string $password, string $confirmation) {
    $this->artisan('maison:create-super-admin', ['--name' => 'Temporary Admin', '--email' => 'temp@example.com'])
        ->expectsQuestion('Password (input is hidden)', $password)
        ->expectsQuestion('Repeat the password', $confirmation)
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'too short' => ['short', 'short'],
    'not repeated correctly' => ['Temp-Secret-2026!', 'Temp-Secret-2027!'],
]);

it('creates nothing when the confirmation is declined', function () {
    $this->artisan('maison:create-super-admin', ['--name' => 'Temporary Admin', '--email' => 'temp@example.com'])
        ->expectsQuestion('Password (input is hidden)', 'Temp-Secret-2026!')
        ->expectsQuestion('Repeat the password', 'Temp-Secret-2026!')
        ->expectsConfirmation(superAdminCreateQuestion('temp@example.com'), 'no')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('deletes the super admin and everything that signs them in', function () {
    $permanent = superAdminAccount();
    $temporary = superAdminAccount(['avatar' => 'avatars/temporary.jpg']);
    Storage::disk('public')->put('avatars/temporary.jpg', 'image');
    DB::table('sessions')->insert(['id' => 'temporary-login', 'user_id' => $temporary->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    DB::table('password_reset_tokens')->insert(['email' => $temporary->email, 'token' => 'token', 'created_at' => now()]);

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email])
        ->expectsQuestion(superAdminDeleteQuestion($temporary), $temporary->email)
        ->assertSuccessful();

    $this->assertModelMissing($temporary);
    $this->assertModelExists($permanent);
    $this->assertDatabaseMissing('model_has_roles', ['model_id' => $temporary->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'temporary-login']);
    $this->assertDatabaseMissing('password_reset_tokens', ['email' => $temporary->email]);
    Storage::disk('public')->assertMissing('avatars/temporary.jpg');
});

it('hands the content to the chosen super admin', function () {
    superAdminAccount();
    $heir = superAdminAccount();
    $temporary = superAdminAccount();

    $post = CommunityPost::factory()->create(['author_id' => $temporary->id]);
    $session = CommunitySession::factory()->create(['host_id' => $temporary->id]);
    CommunitySessionParticipant::factory()->create(['community_session_id' => $session->id, 'user_id' => $temporary->id]);
    $score = CommunitySessionScore::factory()->create([
        'community_session_id' => $session->id,
        'submitted_by' => $temporary->id,
        'team_a' => [$temporary->id],
        'team_b' => [],
    ]);

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email, '--heir' => $heir->email])
        ->expectsQuestion(superAdminDeleteQuestion($temporary), $temporary->email)
        ->assertSuccessful();

    expect($post->fresh()->author_id)->toBe($heir->id)
        ->and($session->fresh()->host_id)->toBe($heir->id)
        ->and($session->participantRecords()->pluck('user_id')->all())->toBe([$heir->id])
        ->and($score->fresh()->submitted_by)->toBe($heir->id)
        ->and($score->fresh()->team_a)->toBe([$heir->id]);
});

it('frees the Founding Circle number the account held', function () {
    superAdminAccount();
    $temporary = superAdminAccount();
    $registrar = app(FoundingCircleRegistrar::class);
    $entry = $registrar->assign($temporary, 19);
    $piece = $registrar->findPiece(Product::founding(), 19);

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email])
        ->expectsQuestion(superAdminDeleteQuestion($temporary), $temporary->email)
        ->assertSuccessful();

    expect(FoundingCircleRegisterEntry::query()->whereKey($entry->id)->exists())->toBeFalse()
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Available);
});

it('deletes nothing when the typed email does not match', function () {
    superAdminAccount();
    $temporary = superAdminAccount();
    $post = CommunityPost::factory()->create(['author_id' => $temporary->id]);

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email])
        ->expectsQuestion(superAdminDeleteQuestion($temporary), 'yes')
        ->assertFailed();

    $this->assertModelExists($temporary);
    expect($post->fresh()->author_id)->toBe($temporary->id);
});

it('never deletes the only super admin', function () {
    $only = superAdminAccount();

    $this->artisan('maison:delete-super-admin', ['--email' => $only->email])
        ->expectsOutputToContain('is the only super admin')
        ->assertFailed();

    $this->assertModelExists($only);
});

it('does not count a super admin who cannot sign in', function (array $attributes) {
    superAdminAccount()->forceFill($attributes)->save();
    $temporary = superAdminAccount();

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email])
        ->expectsOutputToContain('is the only super admin')
        ->assertFailed();

    $this->assertModelExists($temporary);
})->with([
    'unverified email' => [['email_verified_at' => null]],
    'deactivated account' => [['deactivated_at' => '2026-01-01 00:00:00']],
]);

it('only deletes super admins', function () {
    superAdminAccount();
    $customer = User::factory()->create();

    $this->artisan('maison:delete-super-admin', ['--email' => $customer->email])
        ->expectsOutputToContain('is not a super admin')
        ->assertFailed();

    $this->assertModelExists($customer);
});

it('asks for an heir when several other super admins exist', function () {
    superAdminAccount();
    superAdminAccount();
    $temporary = superAdminAccount();

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email])
        ->expectsOutputToContain('--heir=<email>')
        ->assertFailed();

    $this->assertModelExists($temporary);
});

it('refuses an heir who is not another super admin', function (string $heirEmail) {
    superAdminAccount();
    $temporary = superAdminAccount(['email' => 'temporary@example.com']);
    User::factory()->create(['email' => 'customer@example.com']);

    $this->artisan('maison:delete-super-admin', ['--email' => $temporary->email, '--heir' => $heirEmail])
        ->expectsOutputToContain('must belong to another super admin')
        ->assertFailed();

    $this->assertModelExists($temporary);
})->with([
    'a customer' => 'customer@example.com',
    'the account being deleted' => 'temporary@example.com',
]);
