<?php

namespace App\Jobs;

use App\Enums\NotificationEmailType;
use App\Enums\NotificationType;
use App\Enums\PermissionEnum;
use App\Enums\UserType;
use App\Mail\AdminProductNotifyRequest;
use App\Models\ProductNotifyRequest;
use App\Models\User;
use App\Services\AdminMail\NotificationRecipients;
use App\Support\MailLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the team (mail and realtime) and a signed-in requester (realtime) about a
 * new "notify me" signup. The requester's own mail is sent at signup.
 *
 * The team mailboxes are the ones set for new orders. With none set, every admin
 * who may open the heritage area receives it.
 */
class SendProductNotifyRequestAlerts implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    /** A signup withdrawn before this runs has nothing left to announce. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ProductNotifyRequest $notifyRequest) {}

    public function handle(NotificationRecipients $recipients): void
    {
        $this->notifyRequest->loadMissing('product');

        $admins = $this->admins();

        $this->mailTeam($recipients, $admins);
        $this->notifyTeam($admins);
        $this->notifyRequester();
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to announce a product notify request.', [
            'product_notify_request_id' => $this->notifyRequest->id,
            'error' => $exception?->getMessage(),
        ]);
    }

    /**
     * @return Collection<int, User>
     */
    private function admins(): Collection
    {
        return User::query()
            ->where('type', UserType::Admin)
            ->get()
            ->filter(fn (User $user): bool => $user->can(PermissionEnum::HERITAGE_VIEW->value))
            ->values();
    }

    /**
     * @param  Collection<int, User>  $admins
     */
    private function mailTeam(NotificationRecipients $recipients, Collection $admins): void
    {
        $emails = $recipients->configuredFor(NotificationEmailType::Orders);

        if ($emails === []) {
            $emails = $admins->pluck('email')->filter()->unique()->values()->all();
        }

        if ($emails === []) {
            Log::warning('No recipient for a product notify request.', [
                'product_notify_request_id' => $this->notifyRequest->id,
            ]);

            return;
        }

        foreach ($emails as $email) {
            Mail::to($email)
                ->locale(NotificationRecipients::LOCALE)
                ->queue(new AdminProductNotifyRequest($this->notifyRequest));
        }
    }

    /**
     * @param  Collection<int, User>  $admins
     */
    private function notifyTeam(Collection $admins): void
    {
        $locale = NotificationRecipients::LOCALE;
        $product = $this->notifyRequest->product;

        notify_users(
            $admins->pluck('id'),
            NotificationType::Info,
            __('New Notify Me signup', [], $locale),
            __(':email wants to hear when :product is available.', [
                'email' => $this->notifyRequest->email,
                'product' => $product->translated('name', $locale),
            ], $locale),
            [
                'product_notify_request_id' => $this->notifyRequest->id,
                'link_url' => route('admin.products.notify-requests.index', [
                    'locale' => config('maison.default_locale'),
                    'product' => $product,
                ]),
                'link_label' => __('Open the list', [], $locale),
            ],
        );
    }

    private function notifyRequester(): void
    {
        if ($this->notifyRequest->user_id === null) {
            return;
        }

        $locale = MailLocale::resolve($this->notifyRequest->locale);
        $product = $this->notifyRequest->product;

        notify_user(
            $this->notifyRequest->user_id,
            NotificationType::Info,
            __('We will let you know', [], $locale),
            __('We will send you one email as soon as :product is available.', [
                'product' => $product->translated('name', $locale),
            ], $locale),
            [
                'link_url' => route('maison.products.show', ['locale' => $locale, 'product' => $product->slug]),
                'link_label' => __('View the product', [], $locale),
            ],
        );
    }
}
