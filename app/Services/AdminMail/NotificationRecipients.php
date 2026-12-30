<?php

namespace App\Services\AdminMail;

use App\Enums\NotificationEmailType;
use App\Models\NotificationRecipient;
use App\Models\SiteSetting;
use App\Support\TransactionalMail;
use Closure;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * The one place that decides which mailboxes a team notification goes to.
 *
 * Active recipients from the admin list win. When a type has none, the address
 * used before this list existed still receives it, so nothing is ever lost.
 */
class NotificationRecipients
{
    /** The team reads Dutch. */
    public const LOCALE = 'nl';

    /**
     * @return list<string>
     */
    public function emailsFor(NotificationEmailType $type): array
    {
        $configured = $this->configuredFor($type);

        return $configured !== [] ? $configured : $this->fallbackFor($type);
    }

    /**
     * @return list<string>
     */
    public function configuredFor(NotificationEmailType $type): array
    {
        return NotificationRecipient::query()
            ->active()
            ->orderBy('email')
            ->get()
            ->filter(fn (NotificationRecipient $recipient): bool => $recipient->receives($type))
            ->pluck('email')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function fallbackFor(NotificationEmailType $type): array
    {
        $email = match ($type) {
            NotificationEmailType::Contact,
            NotificationEmailType::Feedback,
            NotificationEmailType::ClubCorner => SiteSetting::current()->email_hello,
            NotificationEmailType::Press => SiteSetting::current()->email_press,
            NotificationEmailType::Orders,
            NotificationEmailType::Returns => config('maison.order_admin_email') ?: SiteSetting::current()->email_hello,
        };

        return filled($email) ? [(string) $email] : [];
    }

    /**
     * Queue one message per recipient, so a bad address never blocks the others
     * and a retry never sends someone the same mail twice.
     *
     * @param  Closure(): Mailable  $mailable  Called once per recipient: a mailable keeps its addressees.
     */
    public function queue(NotificationEmailType $type, Closure $mailable): void
    {
        $emails = $this->emailsFor($type);

        if ($emails === []) {
            Log::warning('No recipient for a team notification.', ['type' => $type->value]);

            return;
        }

        foreach ($emails as $email) {
            $this->pendingMail($type, $email)
                ->locale(self::LOCALE)
                ->queue($mailable());
        }
    }

    private function pendingMail(NotificationEmailType $type, string $email): PendingMail
    {
        return match ($type) {
            NotificationEmailType::Orders, NotificationEmailType::Returns => TransactionalMail::to($email),
            default => Mail::to($email),
        };
    }
}
