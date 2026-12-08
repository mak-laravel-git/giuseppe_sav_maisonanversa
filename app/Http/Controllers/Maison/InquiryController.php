<?php

namespace App\Http\Controllers\Maison;

use App\Enums\ContactTopic;
use App\Enums\InquiryType;
use App\Enums\NotificationEmailType;
use App\Enums\RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maison\StoreContactInquiryRequest;
use App\Http\Requests\Maison\StoreContactMessageRequest;
use App\Http\Requests\Maison\StoreCornerInquiryRequest;
use App\Mail\InquiryConfirmation;
use App\Mail\InquiryReceived;
use App\Models\Inquiry;
use App\Models\User;
use App\Services\AdminMail\NotificationRecipients;
use App\Services\Inquiry\InquiryDeviceCookie;
use App\Support\MailLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;

class InquiryController extends Controller
{
    public function __construct(
        private InquiryDeviceCookie $deviceCookie,
        private NotificationRecipients $recipients,
    ) {}

    public function storeContact(StoreContactInquiryRequest $request, string $locale): RedirectResponse
    {
        $validated = $request->validated();
        $kind = InquiryType::from($validated['kind']);
        $deviceToken = $this->deviceCookie->remember($request);

        $inquiry = Inquiry::query()->create([
            'type' => $kind,
            'user_id' => $request->user()?->id,
            'priority' => $this->isPriorityRequester($request->user()),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'subject' => $kind->subject(),
            'message' => $validated['message'] ?? '',
            'meta' => $this->nullableMeta(Arr::only($validated, ['datum', 'moment', 'soort', 'ervaring'])),
            'locale' => $locale,
            'ip' => $request->ip(),
            'device_token' => $deviceToken,
        ]);

        $this->queueMails($inquiry, NotificationEmailType::Feedback);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Your message has been received.'),
        ]);

        return back();
    }

    /**
     * The "Write to us" form. Press questions go to the press recipients; every
     * notification is reply-to the visitor so the House can answer from its inbox.
     */
    public function storeMessage(StoreContactMessageRequest $request, string $locale): RedirectResponse
    {
        $validated = $request->validated();
        $topic = ContactTopic::from($validated['topic']);
        $deviceToken = $this->deviceCookie->remember($request);

        $inquiry = Inquiry::query()->create([
            'type' => InquiryType::Contact,
            'user_id' => $request->user()?->id,
            'priority' => $this->isPriorityRequester($request->user()),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'subject' => InquiryType::Contact->subject().' — '.$topic->label(),
            'topic' => $topic,
            'message' => $validated['message'],
            'meta' => $this->nullableMeta(['order_number' => $validated['order_number'] ?? null]),
            'locale' => $locale,
            'ip' => $request->ip(),
            'device_token' => $deviceToken,
        ]);

        $this->queueMails(
            $inquiry,
            $topic->isPress() ? NotificationEmailType::Press : NotificationEmailType::Contact,
        );

        return back();
    }

    public function storeCorner(StoreCornerInquiryRequest $request, string $locale): RedirectResponse
    {
        $validated = $request->validated();

        $inquiry = Inquiry::query()->create([
            'type' => InquiryType::Corner,
            'user_id' => $request->user()?->id,
            'priority' => $this->isPriorityRequester($request->user()),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'subject' => InquiryType::Corner->subject(),
            'message' => $validated['message'],
            'meta' => [
                'club_name' => $validated['club_name'],
                'location' => $validated['location'],
                'courts' => $validated['courts'],
                'format' => $validated['format'],
            ],
            'locale' => $locale,
            'ip' => $request->ip(),
        ]);

        $this->notifyTeam($inquiry, NotificationEmailType::ClubCorner);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Request received.'),
        ]);

        return back();
    }

    private function isPriorityRequester(?User $user): bool
    {
        return $user !== null && $user->hasRole(RoleEnum::FOUNDING_CIRCLE->value);
    }

    private function queueMails(Inquiry $inquiry, NotificationEmailType $type): void
    {
        $this->notifyTeam($inquiry, $type);

        Mail::to($inquiry->email)
            ->locale(MailLocale::resolve($inquiry->locale))
            ->queue(new InquiryConfirmation($inquiry));
    }

    private function notifyTeam(Inquiry $inquiry, NotificationEmailType $type): void
    {
        $this->recipients->queue($type, fn (): InquiryReceived => new InquiryReceived($inquiry));
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>|null
     */
    private function nullableMeta(array $meta): ?array
    {
        $filtered = array_filter(
            $meta,
            static fn (mixed $value): bool => filled($value),
        );

        return $filtered === [] ? null : $filtered;
    }
}
