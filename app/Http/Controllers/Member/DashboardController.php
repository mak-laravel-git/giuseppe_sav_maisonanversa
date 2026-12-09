<?php

namespace App\Http\Controllers\Member;

use App\Enums\UserGender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\UpdateLetterPreferencesRequest;
use App\Http\Requests\Member\UpdateMemberProfileRequest;
use App\Http\Requests\Settings\ProfileDeactivateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\AccountStatusService;
use App\Services\Newsletter\HeritageLetterSubscription;
use App\Services\Returns\ReturnEligibility;
use App\Support\MailLocale;
use App\Support\MemberPassportPresenter;
use App\Support\OrderPresenter;
use App\Support\PassportPresenter;
use App\Support\PersonName;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

class DashboardController extends Controller implements HasMiddleware
{
    /**
     * Each language in its own name, so members recognise it in any locale.
     *
     * @var array<string, string>
     */
    private const LANGUAGE_NAMES = [
        'nl' => 'Nederlands',
        'en' => 'English',
        'fr' => 'Français',
    ];

    /**
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        $middleware = [
            new Middleware('founding-circle', only: ['heritage', 'passport', 'circle']),
        ];

        if (Features::canManageTwoFactorAuthentication()
            && Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword')) {
            $middleware[] = new Middleware('password.confirm', only: ['security']);
        }

        return $middleware;
    }

    public function index(Request $request, string $locale, PassportPresenter $passport, OrderPresenter $orders): Response
    {
        $user = $request->user();
        $heritage = $passport->heritageOrder($user);
        $number = $heritage?->edition_number !== null
            ? str_pad((string) $heritage->edition_number, 3, '0', STR_PAD_LEFT)
            : '—';

        return Inertia::render('member/dashboard', [
            'member' => [
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'editionNumber' => $number,
                'orderStatus' => $heritage ? $orders->statusLabel($heritage->status) : __('No edition'),
                'reservedAt' => $heritage?->created_at?->translatedFormat('j F Y') ?? '',
            ],
            'stats' => [
                ['label' => __('Edition'), 'value' => $number === '—' ? '—' : 'No.'.$number, 'hint' => __('Founding Edition')],
                ['label' => __('Order'), 'value' => $heritage ? $orders->statusLabel($heritage->status) : __('None'), 'hint' => $heritage?->created_at?->toDateString() ?? ''],
                ['label' => __('Circle'), 'value' => $user->isFoundingCircle() ? __('Member') : __('Not yet'), 'hint' => __('Founding Circle')],
            ],
            'recentOrders' => $user->orders()
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn (Order $order) => $orders->summary($order))
                ->values(),
        ]);
    }

    public function heritage(Request $request, string $locale, PassportPresenter $passport): Response
    {
        $order = $passport->heritageOrder($request->user());

        if ($order === null) {
            return Inertia::render('member/heritage', ['heritage' => null]);
        }

        $order->loadMissing('product');
        $number = str_pad((string) $order->edition_number, 3, '0', STR_PAD_LEFT);

        return Inertia::render('member/heritage', [
            'heritage' => [
                'productName' => $order->product?->translated('name'),
                'editionTotal' => $order->product?->edition_total,
                'editionNumber' => $number,
                'status' => $order->status->label(),
                'deliveryWindow' => $order->product?->translated('expected_delivery_label')
                    ?? $order->shipped_at?->toDateString()
                    ?? __('In production'),
                'certificate' => __('Linked to Nº :number', ['number' => $number]),
                'passport' => __('Four pages · linked to Nº :number', ['number' => $number]),
            ],
        ]);
    }

    public function orders(Request $request, string $locale, OrderPresenter $presenter): Response
    {
        $orders = $request->user()
            ->orders()
            ->with(['product', 'latestPayment', 'items.product'])
            ->latest()
            ->get()
            ->map(fn (Order $order) => $presenter->summary($order))
            ->values();

        return Inertia::render('member/orders', [
            'orders' => $orders,
        ]);
    }

    public function orderShow(
        Request $request,
        string $locale,
        Order $order,
        OrderPresenter $presenter,
        ReturnEligibility $eligibility,
    ): Response {
        abort_unless($order->user_id === $request->user()->id, 403);

        return Inertia::render('member/order-show', [
            'order' => $presenter->detail($order),
            'returns' => $eligibility->forOrder($order),
        ]);
    }

    public function passport(Request $request, string $locale, PassportPresenter $presenter): Response
    {
        $passport = $presenter->forUser($request->user());

        return Inertia::render('member/passport', [
            'passport' => $passport,
        ]);
    }

    public function lidpaspoort(Request $request, string $locale, MemberPassportPresenter $presenter): Response
    {
        return Inertia::render('member/lidpaspoort', [
            'passport' => $presenter->forUser($request->user(), $locale),
        ]);
    }

    public function circle(Request $request, string $locale, PassportPresenter $presenter): Response
    {
        $card = $presenter->circleCard($request->user());

        return Inertia::render('member/circle', [
            'card' => $card,
        ]);
    }

    public function letter(Request $request, string $locale, HeritageLetterSubscription $subscription): Response
    {
        $subscriptions = $subscription->subscriptionsFor($request->user())
            ->map(fn (NewsletterSubscriber $subscriber): array => [
                'id' => $subscriber->id,
                'email' => $subscriber->email,
                'source' => $subscriber->source->value,
                'status' => $subscriber->status->value,
                'preferences' => $subscriber->topicPreferences(),
                'joined_at' => $subscriber->consent_at?->toDateString()
                    ?? $subscriber->created_at?->toDateString(),
            ])
            ->values();

        return Inertia::render('member/letter', [
            'subscriptions' => $subscriptions,
        ]);
    }

    public function emailPreferences(Request $request, string $locale, HeritageLetterSubscription $subscription): Response
    {
        $subscriber = NewsletterSubscriber::query()
            ->where('email', Str::lower($request->user()->email))
            ->first();

        return Inertia::render('member/email-preferences', [
            'preferences' => $subscriber
                ? $subscription->normalizePreferences($subscriber->preferences ?? [])
                : [
                    'heritageLetter' => false,
                    'productUpdates' => false,
                    'events' => false,
                ],
            'status' => $subscriber?->status->value,
            'sessionEmails' => (bool) $request->user()->session_emails,
        ]);
    }

    /**
     * Session mails only; the in-app notifications cannot be switched off.
     */
    public function updateSessionEmails(Request $request, string $locale): RedirectResponse
    {
        $validated = $request->validate([
            'session_emails' => ['required', 'boolean'],
        ]);

        $request->user()->update(['session_emails' => $validated['session_emails']]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferences saved.')]);

        return back();
    }

    public function updateEmailPreferences(
        UpdateLetterPreferencesRequest $request,
        string $locale,
        HeritageLetterSubscription $subscription,
    ): RedirectResponse {
        $subscription->applyPreferences(
            $request->user(),
            $request->validated(),
            $request,
            $locale,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferences saved.')]);

        return back();
    }

    public function profile(Request $request, string $locale): Response
    {
        return Inertia::render('member/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'genders' => UserGender::options(),
            'preferredLocale' => MailLocale::resolve($request->user()->locale),
            'showFirstNameOnCards' => (bool) $request->user()->show_first_name_on_cards,
            'locales' => array_map(
                fn (string $code): array => ['value' => $code, 'label' => self::LANGUAGE_NAMES[$code] ?? strtoupper($code)],
                config('maison.locales'),
            ),
        ]);
    }

    public function updateProfile(
        UpdateMemberProfileRequest $request,
        string $locale,
        HeritageLetterSubscription $subscription,
    ): RedirectResponse {
        $user = $request->user();
        $previousEmail = $user->email;
        $firstName = (string) $request->validated('first_name');
        $lastName = (string) ($request->validated('last_name') ?? '');

        $user->fill([
            ...$request->safe()->only(['email', 'gender', 'locale', 'show_first_name_on_cards']),
            'first_name' => $firstName,
            'last_name' => $lastName !== '' ? $lastName : null,
            'name' => PersonName::compose($firstName, $lastName),
        ]);

        $emailChanged = $user->isDirty('email');

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($request->hasFile('avatar')) {
            $this->deleteAvatar($user);
            $user->avatar = $request->file('avatar')->store('avatars', 'public');
        } elseif ($request->boolean('remove_avatar')) {
            $this->deleteAvatar($user);
            $user->avatar = null;
        }

        $user->save();

        if ($emailChanged) {
            $subscription->rebindEmail($previousEmail, $user);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('member.profile');
    }

    public function security(TwoFactorAuthenticationRequest $request, string $locale): Response
    {
        $props = [
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirmPassword');
        }

        return Inertia::render('member/security', $props);
    }

    public function deactivate(
        ProfileDeactivateRequest $request,
        AccountStatusService $accounts,
        string $locale,
    ): RedirectResponse {
        $user = $request->user();

        Auth::logout();

        $accounts->deactivate($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function deleteAvatar(User $user): void
    {
        if ($user->avatar) {
            Storage::disk('public')->delete($user->avatar);
        }
    }
}
