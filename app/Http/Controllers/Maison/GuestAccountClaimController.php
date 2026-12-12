<?php

namespace App\Http\Controllers\Maison;

use App\Enums\UserGender;
use App\Http\Controllers\Controller;
use App\Models\GuestOrderClaim;
use App\Models\User;
use App\Services\Auth\PostLoginRedirectService;
use App\Services\Auth\UserRegistrationService;
use App\Services\Checkout\GuestOrderClaims;
use App\Support\StorefrontGates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The page behind the link in a guest order's email: open an account with the
 * email the order was paid with, or add the order to the account that has it.
 */
class GuestAccountClaimController extends Controller
{
    public function __construct(private GuestOrderClaims $claims) {}

    public function show(Request $request, string $locale, string $token): SymfonyResponse
    {
        $claim = $this->claims->find($token);

        $props = $claim === null
            ? ['state' => 'invalid']
            : $this->props($request, $claim);

        return Inertia::render('maison/claim-account', $props)
            ->toResponse($request)
            ->setStatusCode($claim === null ? 410 : 200)
            ->withHeaders(['Referrer-Policy' => 'no-referrer']);
    }

    /**
     * Opens the account with the order's email and adds the order to it.
     */
    public function store(Request $request, string $locale, string $token, UserRegistrationService $registration): RedirectResponse
    {
        $claim = $this->claims->find($token);

        abort_if($claim === null, 410);
        abort_if(Auth::check(), 403);

        if (! StorefrontGates::registrationEnabled()) {
            throw ValidationException::withMessages([
                'password' => __('Registration is temporarily paused. Please try again soon.'),
            ]);
        }

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::enum(UserGender::class)],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ]);

        if (User::query()->whereRaw('LOWER(email) = ?', [$claim->email])->exists()) {
            throw ValidationException::withMessages([
                'password' => __('There is already an account with this email address. Please log in.'),
            ]);
        }

        $user = DB::transaction(function () use ($registration, $claim, $input): User {
            $user = $registration->register([
                'name' => $input['name'],
                'email' => $claim->email,
                'password' => $input['password'],
                'gender' => $input['gender'],
            ]);

            // Whoever opened the link read the mailbox: the email is verified.
            $user->forceFill(['email_verified_at' => now()])->save();

            return $user;
        });

        $this->attach($claim, $user);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->to(app(PostLoginRedirectService::class)->dashboardUrlFor($user, $request));
    }

    /**
     * Adds the order to the account the member is logged in with.
     */
    private function attach(GuestOrderClaim $claim, User $user): void
    {
        try {
            $this->claims->attach($claim, $user);
        } catch (RuntimeException) {
            abort(410);
        }
    }

    public function update(Request $request, string $locale, string $token): RedirectResponse
    {
        $claim = $this->claims->find($token);
        $user = $request->user();

        abort_if($claim === null, 410);
        abort_if($user === null, 401);

        if (Str::lower((string) $user->email) !== $claim->email) {
            throw ValidationException::withMessages([
                'email' => __('Please log in with the email address of the order.'),
            ]);
        }

        $this->attach($claim, $user);

        return redirect()->to(app(PostLoginRedirectService::class)->dashboardUrlFor($user, $request));
    }

    /**
     * @return array<string, mixed>
     */
    private function props(Request $request, GuestOrderClaim $claim): array
    {
        $user = $request->user();
        $exists = User::query()->whereRaw('LOWER(email) = ?', [$claim->email])->exists();

        $state = match (true) {
            $user !== null && Str::lower((string) $user->email) === $claim->email => 'attach',
            $user !== null => 'wrong_account',
            $exists => 'login',
            default => 'register',
        };

        return [
            'state' => $state,
            'email' => $claim->email,
            'name' => (string) $claim->order?->name,
            'reference' => $claim->order?->reference(),
            'genders' => UserGender::options(),
            'registration_open' => StorefrontGates::registrationEnabled(),
        ];
    }
}
