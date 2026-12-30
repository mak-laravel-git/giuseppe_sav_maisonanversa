<?php

namespace App\Support;

use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;

/**
 * Mail about an order, a return or an account. It goes out through its own mail
 * server when one is set up, because the newsletter provider adds an unsubscribe
 * link to everything it sends. Newsletters and notices keep the default mailer.
 */
final class TransactionalMail
{
    public static function to(mixed $users): PendingMail
    {
        return Mail::mailer(config('mail.transactional'))->to($users);
    }
}
