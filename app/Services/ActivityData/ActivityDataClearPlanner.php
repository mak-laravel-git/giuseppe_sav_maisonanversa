<?php

namespace App\Services\ActivityData;

use App\Enums\InquiryType;
use App\Enums\SubscriberStatus;
use App\Models\CommunityComment;
use App\Models\CommunityEvent;
use App\Models\CommunityPost;
use App\Models\CommunitySession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Works out what clearing the activity data would delete. Reads only.
 *
 * Goes: all community content (posts, sessions, events and everything hanging
 * off them), every in-app notification, the admin Appointments and Feedback
 * inboxes, and every Heritage Letter signup. Everything else stays, including
 * clubs, accounts, orders and Club Corner requests.
 */
class ActivityDataClearPlanner
{
    /**
     * The only tables that lose rows. Children come before their parents, so a
     * foreign key cascade never removes a row that was not backed up.
     *
     * @var array<string, string> Table => group shown to the operator.
     */
    public const TARGET_TABLES = [
        'translations' => 'Community',
        'community_session_message_attachments' => 'Community',
        'community_session_chat_reads' => 'Community',
        'community_session_messages' => 'Community',
        'community_session_scores' => 'Community',
        'community_session_participants' => 'Community',
        'community_sessions' => 'Community',
        'community_likes' => 'Community',
        'community_post_hides' => 'Community',
        'community_reports' => 'Community',
        'community_comments' => 'Community',
        'community_posts' => 'Community',
        'event_rsvps' => 'Community',
        'community_events' => 'Community',
        'user_notifications' => 'Notifications',
        'app_notifications' => 'Notifications',
        'notifications' => 'Notifications',
        'inquiries' => 'Appointments & feedback',
        'newsletter_subscribers' => 'Heritage Letter',
        'product_notify_requests' => 'Notify Me signups',
    ];

    /** Not one row may be added to or removed from these. */
    private const UNTOUCHED_TABLES = [
        'users', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions',
        'subscriptions', 'subscription_items', 'orders', 'order_items', 'payments', 'order_status_events', 'order_returns',
        'return_items', 'return_photos', 'return_events', 'products', 'product_sections',
        'product_section_items', 'product_faqs', 'edition_pieces', 'opening_offers',
        'founding_circle_register', 'founding_circle_claims', 'clubs', 'data_imports', 'data_import_rows',
        'data_exports', 'journal_articles', 'faqs', 'dressing_items', 'legal_pages', 'home_heroes',
        'story_pages', 'seo_metas', 'site_settings', 'commerce_settings', 'posts', 'attachments',
        'notification_recipients', 'contact_page_contents', 'cart_items', 'cart_gifts',
    ];

    /** Tables that lose only some of their rows. */
    private const PARTLY_CLEARED_TABLES = ['translations', 'inquiries'];

    private const TRANSLATED_MODELS = [
        CommunityPost::class,
        CommunityComment::class,
        CommunitySession::class,
        CommunityEvent::class,
    ];

    /**
     * The rows of a target table that are to be deleted. Planning, locking,
     * deleting and checking all go through here, so they cannot disagree.
     */
    public function targetRows(string $table): Builder
    {
        if (! array_key_exists($table, self::TARGET_TABLES)) {
            throw new InvalidArgumentException("{$table} is not a table this command may delete from.");
        }

        $query = DB::table($table);

        return match ($table) {
            'translations' => $query->whereIn('translatable_type', array_map(
                fn (string $model): string => (new $model)->getMorphClass(),
                self::TRANSLATED_MODELS,
            )),
            'inquiries' => $query->whereIn('type', $this->inquiryTypeValues()),
            default => $query,
        };
    }

    public function build(): ActivityDataClearPlan
    {
        $rows = [];

        foreach (array_keys(self::TARGET_TABLES) as $table) {
            $rows[$table] = $this->targetRows($table)->orderBy('id')->pluck('id')->all();
        }

        [$uploads, $skippedUploads] = $this->uploads($rows['community_sessions']);

        return new ActivityDataClearPlan(
            target: implode(' | ', [
                DB::connection()->getName(),
                DB::connection()->getDatabaseName(),
                (string) config('app.url'),
            ]),
            rows: $rows,
            kept: $this->kept(),
            uploads: $uploads,
            skippedUploads: $skippedUploads,
            inquiryTypes: $this->inquiryTypes(),
            subscribers: $this->subscribers(),
            warnings: $this->warnings(),
        );
    }

    /**
     * @return list<string>
     */
    private function inquiryTypeValues(): array
    {
        return array_map(
            fn (InquiryType $type): string => $type->value,
            [...InquiryType::appointmentInbox(), ...InquiryType::messagesInbox(), InquiryType::Feedback],
        );
    }

    /**
     * @return array<string, int>
     */
    private function kept(): array
    {
        $kept = [];

        foreach (self::UNTOUCHED_TABLES as $table) {
            $kept[$table] = DB::table($table)->count();
        }

        foreach (self::PARTLY_CLEARED_TABLES as $table) {
            $kept[$table] = DB::table($table)->count() - $this->targetRows($table)->count();
        }

        return $kept;
    }

    /**
     * Event images and chat attachments. Only paths inside their own upload
     * folder are ever deleted.
     *
     * @param  list<int|string>  $sessionIds
     * @return array{0: list<string>, 1: list<string>}
     */
    private function uploads(array $sessionIds): array
    {
        $stored = [
            'community-events/' => DB::table('community_events')->orderBy('id')->pluck('thumbnail')->all(),
            'session-chat/' => DB::table('community_session_message_attachments')->orderBy('id')->pluck('path')->all(),
        ];

        // Files left in a session's chat folder without a row go with the folder.
        foreach ($sessionIds as $id) {
            array_push($stored['session-chat/'], ...Storage::disk('public')->allFiles("session-chat/{$id}"));
        }

        $uploads = [];
        $skipped = [];

        foreach ($stored as $folder => $paths) {
            foreach (array_filter($paths) as $path) {
                if (Str::startsWith($path, $folder) && ! Str::contains($path, '..')) {
                    $uploads[$path] = $path;
                } else {
                    $skipped[$path] = $path;
                }
            }
        }

        return [array_values($uploads), array_values($skipped)];
    }

    /**
     * @return list<array{type: string, action: string, rows: int}>
     */
    private function inquiryTypes(): array
    {
        $deleted = $this->inquiryTypeValues();

        return DB::table('inquiries')
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->orderBy('type')
            ->get()
            ->map(fn (object $row): array => [
                'type' => (string) $row->type,
                'action' => in_array($row->type, $deleted, true) ? 'DELETE' : 'keep',
                'rows' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * @return list<array{source: string, status: string, rows: int}>
     */
    private function subscribers(): array
    {
        return DB::table('newsletter_subscribers')
            ->selectRaw('source, status, count(*) as total')
            ->groupBy('source', 'status')
            ->orderBy('source')
            ->orderBy('status')
            ->get()
            ->map(fn (object $row): array => [
                'source' => (string) $row->source,
                'status' => (string) $row->status,
                'rows' => (int) $row->total,
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function warnings(): array
    {
        $warnings = [];

        $upcomingSessions = CommunitySession::query()->upcoming()->count();

        if ($upcomingSessions > 0) {
            $warnings[] = "{$upcomingSessions} upcoming session(s) will be removed. Players get no email.";
        }

        $upcomingBookings = DB::table('event_rsvps')
            ->whereIn('community_event_id', DB::table('community_events')->where('starts_at', '>', now())->select('id'))
            ->count();

        if ($upcomingBookings > 0) {
            $warnings[] = "{$upcomingBookings} booking(s) for upcoming events will be removed. Guests get no email.";
        }

        $officialPosts = DB::table('community_posts')->where('is_official', true)->count();

        if ($officialPosts > 0) {
            $warnings[] = "{$officialPosts} official Maison post(s) are included.";
        }

        $unseen = $this->targetRows('inquiries')->whereNull('seen_at')->count();

        if ($unseen > 0) {
            $warnings[] = "{$unseen} appointment, contact or feedback request(s) were never opened by staff.";
        }

        $subscribed = DB::table('newsletter_subscribers')->where('status', SubscriberStatus::Subscribed->value)->count();

        if ($subscribed > 0) {
            $warnings[] = "{$subscribed} active Heritage Letter signup(s) and their consent records will be removed. Export them first if you still need them.";
        }

        if (DB::table('newsletter_subscribers')->exists()) {
            $warnings[] = 'Brevo is NOT changed: these contacts stay on the Brevo list. Unsubscribe links this site already emailed stop working.';
        }

        $waiting = DB::table('product_notify_requests')->whereNull('notified_at')->count();

        if ($waiting > 0) {
            $warnings[] = "{$waiting} Notify Me signup(s) are still waiting for their mail and will be removed.";
        }

        $queued = $this->queuedJobs();

        if ($queued > 0) {
            $warnings[] = "{$queued} job(s) are waiting in the queue. Let the queue finish before you execute.";
        }

        return $warnings;
    }

    private function queuedJobs(): int
    {
        try {
            return (int) Queue::size();
        } catch (Throwable) {
            return 0;
        }
    }
}
