<?php

namespace App\Http\Middleware;

use App\Enums\ReturnStatus;
use App\Models\BagContent;
use App\Models\CommerceSetting;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Services\Auth\PostLoginRedirectService;
use App\Services\Checkout\BagResolver;
use App\Services\Community\SessionChatService;
use App\Services\FoundingCircle\FoundingCircleRegisterSnapshot;
use App\Services\Notifications\InboxService;
use App\Support\AdminTypePermissionBypass;
use App\Support\CartPresenter;
use App\Support\Imagery;
use App\Support\Seo\MaisonSeo;
use App\Support\ShippingAddress;
use App\Support\StorefrontGates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * The bag of the member, or of the guest bag on this device; an empty one for a
     * visitor who has not put anything in a bag yet.
     *
     * @return array<string, mixed>
     */
    private function bagContents(Request $request): array
    {
        $owner = app(BagResolver::class)->for($request);
        $presenter = app(CartPresenter::class);

        return $owner !== null ? $presenter->for($owner) : $presenter->empty();
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        $user?->load('roles', 'permissions');

        $redirects = app(PostLoginRedirectService::class);

        /** Built once per request, however many props read it. */
        $bagContents = null;
        $bag = function () use ($request, $user, &$bagContents): ?array {
            if ($user !== null && ! $user->isCustomer()) {
                return null;
            }

            return $bagContents ??= $this->bagContents($request);
        };

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            /*
             * Shell-critical props use always() so partial reloads and instant
             * visits cannot leave the admin/public chrome without auth, locale,
             * or imagery metadata.
             */
            'auth' => Inertia::always([
                'user' => $user ? array_merge($user->toArray(), [
                    'roles' => $user->getRoleNames(),
                    // TEMPORARY — AdminTypePermissionBypass shares every permission
                    // name so the sidebar matches full staff access.
                    'permissions' => AdminTypePermissionBypass::grants($user)
                        ? AdminTypePermissionBypass::allPermissionNames()
                        : $user->getAllPermissions()->pluck('name'),
                    'is_super_admin' => $user->hasRole('super-admin'),
                    'type' => $user->type->value,
                    'is_admin' => $user->isAdmin(),
                    'is_founding_circle' => $user->isFoundingCircle(),
                    'dashboard_url' => $redirects->dashboardUrlFor($user, $request),
                    'avatar_url' => $user->avatar
                        ? Storage::disk('public')->url($user->avatar)
                        : null,
                ]) : null,
            ]),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            /*
             * Resolved lazily: Inertia collects shared data before route
             * middleware runs, so reading the locale eagerly would capture the
             * application default rather than the one SetLocale applies.
             */
            'locale' => Inertia::always(fn () => app()->getLocale()),
            'availableLocales' => Inertia::always(config('maison.locales')),
            'appUrl' => Inertia::always(config('app.url')),
            'seoImage' => config('maison.seo.image'),
            'seo' => Inertia::always(fn (): array => MaisonSeo::document($request)),
            'cookieConsent' => fn () => $request->cookie('maison_consent'),
            'checkout' => fn (): array => [
                ...Product::checkoutShare(viewer: $request->user()),
                'shippingCountries' => config('maison.checkout.shipping_countries', []),
                'savedAddress' => ShippingAddress::lastUsedBy($request->user()),
            ],
            'registration' => fn (): array => [
                'enabled' => StorefrontGates::registrationEnabled(),
            ],
            'foundingRegister' => Inertia::always(fn (): array => app(FoundingCircleRegisterSnapshot::class)->share()),
            'commerce' => fn (): array => CommerceSetting::current()->toShare(),
            'site' => Inertia::always(fn (): array => SiteSetting::current()->toShare()),

            /*
             * Which of the site's photographs exist yet. Everything else falls
             * back to a placeholder rather than requesting a missing file. The
             * original room PNGs are left out: only their AVIF/WebP are served.
             */
            'availableImages' => Inertia::always(Imagery::sharedPaths()),
            /*
             * Lines in the cart, for the header's bag on every page. Only a signed-in
             * customer has a cart; staff and guests get null and no bag. Not called
             * `cart`: the cart page's own prop would replace it.
             */
            'cartCount' => Inertia::always(function () use ($bag): ?int {
                $contents = $bag();

                return $contents === null ? null : count($contents['lines']);
            }),
            /*
             * The bag's contents for the slide-in panel, which opens on any page.
             * Null for guests and staff. Reading it lets go of numbers whose hold
             * has run out, which is why the count above is taken from it.
             */
            'bag' => Inertia::always($bag),
            /** The editable bag wording in the visitor's language, defaults filled in. */
            'bagTexts' => fn (): array => BagContent::forLocale(app()->getLocale()),
            'notifications' => fn (): ?array => $user ? [
                'unreadCount' => app(InboxService::class)->unreadCount($user),
                'preview' => app(InboxService::class)->preview($user),
            ] : null,
            'chat' => fn (): ?array => $user ? [
                'unreadTotal' => app(SessionChatService::class)->unreadTotal($user),
            ] : null,
            'returns' => fn (): ?array => $user?->isAdmin() ? [
                'openCount' => OrderReturn::query()
                    ->where('status', ReturnStatus::Requested->value)
                    ->count(),
            ] : null,
            'flash' => [
                'open_auth_modal' => fn () => $request->session()->get('open_auth_modal'),
                'status' => fn () => $request->session()->get('status'),
            ],
        ];
    }
}
