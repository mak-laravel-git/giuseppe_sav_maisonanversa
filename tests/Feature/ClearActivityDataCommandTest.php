<?php

use App\Models\AppNotification;
use App\Models\Club;
use App\Models\CommunityComment;
use App\Models\CommunityEvent;
use App\Models\CommunityLike;
use App\Models\CommunityPost;
use App\Models\CommunityPostHide;
use App\Models\CommunityReport;
use App\Models\CommunitySession;
use App\Models\CommunitySessionChatRead;
use App\Models\CommunitySessionMessage;
use App\Models\CommunitySessionMessageAttachment;
use App\Models\CommunitySessionParticipant;
use App\Models\CommunitySessionScore;
use App\Models\EventRsvp;
use App\Models\Inquiry;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ActivityData\ActivityDataClearPlanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Mail::fake();
});

/**
 * One row of everything the command deletes, next to things that must survive it.
 *
 * @return array{club: Club, session: CommunitySession, subscriber: NewsletterSubscriber, corner: Inquiry, order: Order}
 */
function clearableActivity(): array
{
    $member = User::factory()->create();
    $club = Club::factory()->create(['image_path' => 'clubs/club.jpg']);

    $session = CommunitySession::factory()->create(['host_id' => $member->id, 'club_id' => $club->id]);
    CommunitySessionParticipant::factory()->create(['community_session_id' => $session->id]);
    CommunitySessionScore::factory()->create(['community_session_id' => $session->id]);
    $message = CommunitySessionMessage::factory()->create(['community_session_id' => $session->id]);
    CommunitySessionMessageAttachment::factory()->create([
        'message_id' => $message->id,
        'path' => "session-chat/{$session->id}/photo.jpg",
    ]);
    CommunitySessionChatRead::query()->create([
        'user_id' => $member->id,
        'community_session_id' => $session->id,
        'last_read_at' => now(),
    ]);

    $post = CommunityPost::factory()->create();
    $comment = CommunityComment::factory()->create(['community_post_id' => $post->id]);
    CommunityLike::factory()->create(['community_post_id' => $post->id]);
    CommunityPostHide::query()->create(['user_id' => $member->id, 'community_post_id' => $post->id]);
    CommunityReport::factory()->create(['community_post_id' => $post->id]);

    $event = CommunityEvent::factory()->create(['thumbnail' => 'community-events/cover.jpg']);
    EventRsvp::factory()->create(['community_event_id' => $event->id]);

    UserNotification::factory()->create();
    UserNotification::factory()->create(['deleted_at' => now()]);
    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'test',
        'notifiable_type' => $member->getMorphClass(),
        'notifiable_id' => $member->id,
        'data' => '{}',
    ]);

    Inquiry::factory()->appointment()->create();
    Inquiry::factory()->consult()->create();
    Inquiry::factory()->contact()->create();
    Inquiry::factory()->feedback()->create();
    $corner = Inquiry::factory()->corner()->create();

    $subscriber = NewsletterSubscriber::factory()->create(['email' => 'reader@example.com']);

    foreach ([$post, $comment, $session, $event, $club] as $model) {
        $model->translations()->updateOrCreate(
            ['locale' => 'fr', 'column' => 'test'],
            ['value' => 'Bonjour', 'source_hash' => 'test'],
        );
    }

    $public = Storage::disk('public');
    $public->put("session-chat/{$session->id}/photo.jpg", 'photo');
    $public->put("session-chat/{$session->id}/leftover.jpg", 'leftover');
    $public->put('community-events/cover.jpg', 'cover');
    $public->put('clubs/club.jpg', 'club');
    Storage::disk('local')->put("match-cards/{$session->id}/story.png", 'card');

    return [
        'club' => $club,
        'session' => $session,
        'subscriber' => $subscriber,
        'corner' => $corner,
        'order' => Order::factory()->create(),
    ];
}

function clearActivityPlanCode(): string
{
    return app(ActivityDataClearPlanner::class)->build()->code();
}

function clearActivityQuestion(): string
{
    $database = DB::connection()->getDatabaseName();

    return "This permanently deletes the data listed above from database \"{$database}\". Type DELETE to continue";
}

it('changes nothing on a dry run', function () {
    ['session' => $session, 'subscriber' => $subscriber] = clearableActivity();

    $this->artisan('maison:clear-activity-data')
        ->expectsOutputToContain('DRY RUN: nothing was changed.')
        ->expectsOutputToContain(clearActivityPlanCode())
        ->assertSuccessful();

    $this->assertModelExists($session);
    $this->assertModelExists($subscriber);
    $this->assertDatabaseCount('inquiries', 5);
    $this->assertDatabaseCount('user_notifications', 2);
    Storage::disk('public')->assertExists('community-events/cover.jpg');
    expect(Storage::disk('local')->allFiles('activity-data-clear'))->toBe([]);
});

it('deletes the activity data and nothing else', function () {
    ['club' => $club, 'session' => $session, 'corner' => $corner, 'order' => $order] = clearableActivity();
    $users = User::query()->count();
    $clubs = Club::query()->count();
    $otherTranslations = DB::table('translations')
        ->whereNotIn('translatable_type', [CommunityPost::class, CommunityComment::class, CommunitySession::class, CommunityEvent::class])
        ->count();
    Queue::fake();
    Http::fake();

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => clearActivityPlanCode()])
        ->expectsQuestion(clearActivityQuestion(), 'DELETE')
        ->assertSuccessful();

    foreach ([
        'community_posts', 'community_comments', 'community_likes', 'community_post_hides', 'community_reports',
        'community_sessions', 'community_session_participants', 'community_session_scores',
        'community_session_messages', 'community_session_message_attachments', 'community_session_chat_reads',
        'community_events', 'event_rsvps', 'user_notifications', 'app_notifications', 'notifications',
        'newsletter_subscribers',
    ] as $table) {
        $this->assertDatabaseCount($table, 0);
    }

    expect(Inquiry::query()->pluck('id')->all())->toBe([$corner->id])
        ->and(User::query()->count())->toBe($users)
        ->and(Club::query()->count())->toBe($clubs)
        ->and(DB::table('translations')->count())->toBe($otherTranslations);

    $this->assertModelExists($order);
    $this->assertDatabaseHas('translations', ['translatable_type' => Club::class, 'translatable_id' => $club->id]);

    $public = Storage::disk('public');
    $public->assertMissing("session-chat/{$session->id}/photo.jpg");
    $public->assertMissing("session-chat/{$session->id}/leftover.jpg");
    $public->assertMissing('community-events/cover.jpg');
    $public->assertExists('clubs/club.jpg');
    Storage::disk('local')->assertMissing("match-cards/{$session->id}/story.png");

    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

it('backs up the deleted rows and uploaded files before removing them', function () {
    ['session' => $session, 'corner' => $corner] = clearableActivity();

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => clearActivityPlanCode()])
        ->expectsQuestion(clearActivityQuestion(), 'DELETE')
        ->assertSuccessful();

    $local = Storage::disk('local');
    [$directory] = $local->directories('activity-data-clear');
    $backup = json_decode($local->get("{$directory}/rows.json"), true);

    expect($backup['newsletter_subscribers'][0]['email'])->toBe('reader@example.com')
        ->and($backup['inquiries'])->toHaveCount(4)
        ->and(array_column($backup['inquiries'], 'id'))->not->toContain($corner->id)
        ->and($local->get("{$directory}/files/session-chat/{$session->id}/photo.jpg"))->toBe('photo')
        ->and($local->get("{$directory}/files/session-chat/{$session->id}/leftover.jpg"))->toBe('leftover')
        ->and($local->get("{$directory}/files/community-events/cover.jpg"))->toBe('cover');
});

it('never deletes a stored file outside the upload folders', function () {
    CommunityEvent::factory()->create(['thumbnail' => 'products/racket.jpg']);
    Storage::disk('public')->put('products/racket.jpg', 'racket');

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => clearActivityPlanCode()])
        ->expectsOutputToContain('outside its upload folder')
        ->expectsQuestion(clearActivityQuestion(), 'DELETE')
        ->assertSuccessful();

    $this->assertDatabaseCount('community_events', 0);
    Storage::disk('public')->assertExists('products/racket.jpg');
});

it('refuses to execute without the plan code of a reviewed dry run', function () {
    $subscriber = NewsletterSubscriber::factory()->create();

    $this->artisan('maison:clear-activity-data', ['--execute' => true])
        ->expectsOutputToContain('Add --plan=<code>')
        ->assertFailed();

    $this->assertModelExists($subscriber);
});

it('refuses to execute when the data changed after the dry run', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    $reviewed = clearActivityPlanCode();
    $appointment = Inquiry::factory()->appointment()->create();

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => $reviewed])
        ->expectsOutputToContain('does not match the current data')
        ->assertFailed();

    $this->assertModelExists($subscriber);
    $this->assertModelExists($appointment);
});

it('refuses a plan code reviewed on another installation', function () {
    $subscriber = NewsletterSubscriber::factory()->create();
    config(['app.url' => 'https://staging.example.com']);
    $reviewed = clearActivityPlanCode();
    config(['app.url' => 'https://live.example.com']);

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => $reviewed])
        ->expectsOutputToContain('does not match the current data')
        ->assertFailed();

    $this->assertModelExists($subscriber);
});

it('changes nothing when the confirmation word is not typed', function (string $answer) {
    $subscriber = NewsletterSubscriber::factory()->create();
    $notification = AppNotification::factory()->create();

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => clearActivityPlanCode()])
        ->expectsQuestion(clearActivityQuestion(), $answer)
        ->expectsOutputToContain('Aborted. Nothing was changed.')
        ->assertFailed();

    $this->assertModelExists($subscriber);
    $this->assertModelExists($notification);
})->with(['yes', 'delete', '']);

it('rolls everything back and keeps the files when a table that must stay changes', function () {
    ['club' => $club, 'session' => $session, 'subscriber' => $subscriber] = clearableActivity();

    // Stands in for an unexpected cascade: deleting a signup also removes the clubs.
    DB::unprepared('CREATE TRIGGER unexpected_cascade AFTER DELETE ON newsletter_subscribers FOR EACH ROW BEGIN DELETE FROM clubs; END');

    $this->artisan('maison:clear-activity-data', ['--execute' => true, '--plan' => clearActivityPlanCode()])
        ->expectsQuestion(clearActivityQuestion(), 'DELETE')
        ->expectsOutputToContain('rolled back')
        ->assertFailed();

    $this->assertModelExists($club);
    $this->assertModelExists($session);
    $this->assertModelExists($subscriber);
    $this->assertDatabaseCount('inquiries', 5);
    Storage::disk('public')->assertExists("session-chat/{$session->id}/photo.jpg");
    Storage::disk('public')->assertExists('community-events/cover.jpg');
});
