<?php

namespace App\Http\Controllers\Admin;

use App\Enums\NotificationEmailType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveNotificationRecipientRequest;
use App\Mail\NotificationTestMail;
use App\Models\NotificationRecipient;
use App\Services\AdminMail\NotificationRecipients;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class NotificationRecipientController extends Controller
{
    public function index(NotificationRecipients $recipients, string $locale): Response
    {
        return Inertia::render('admin/notification-emails/index', [
            'recipients' => NotificationRecipient::query()
                ->orderBy('email')
                ->get()
                ->map(fn (NotificationRecipient $recipient): array => [
                    'id' => $recipient->id,
                    'email' => $recipient->email,
                    'name' => $recipient->name,
                    'types' => $recipient->types,
                    'is_active' => $recipient->is_active,
                ])
                ->all(),
            'types' => NotificationEmailType::options(),
            'routing' => array_map(
                fn (NotificationEmailType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'emails' => $recipients->emailsFor($type),
                    'is_fallback' => $recipients->configuredFor($type) === [],
                ],
                NotificationEmailType::cases(),
            ),
        ]);
    }

    public function store(SaveNotificationRecipientRequest $request, string $locale): RedirectResponse
    {
        NotificationRecipient::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification email added.')]);

        return back();
    }

    public function update(
        SaveNotificationRecipientRequest $request,
        string $locale,
        NotificationRecipient $notificationRecipient,
    ): RedirectResponse {
        $notificationRecipient->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification email updated.')]);

        return back();
    }

    public function destroy(string $locale, NotificationRecipient $notificationRecipient): RedirectResponse
    {
        $notificationRecipient->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification email removed.')]);

        return back();
    }

    /**
     * Sends straight away, not through the queue, so a broken mail setup shows
     * up on the screen of whoever pressed the button.
     */
    public function test(string $locale, NotificationRecipient $notificationRecipient): RedirectResponse
    {
        try {
            Mail::to($notificationRecipient->email)
                ->locale(NotificationRecipients::LOCALE)
                ->send(new NotificationTestMail);
        } catch (Throwable $exception) {
            report($exception);

            Inertia::flash('toast', ['type' => 'error', 'message' => __('The test email could not be sent. Check the mail settings.')]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Test email sent.')]);

        return back();
    }
}
