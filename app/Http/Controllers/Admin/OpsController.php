<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignCircleMemberRequest;
use App\Http\Requests\Admin\ResolveCommunityReportRequest;
use App\Http\Requests\Admin\UpdateCircleRegisterNumberRequest;
use App\Http\Requests\Admin\UpdateHeritageProductRequest;
use App\Models\CommunityPost;
use App\Models\CommunityReport;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderStatusService;
use App\Services\Edition\EditionInventory;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use App\Support\Carrier;
use App\Support\CommunityPostPresenter;
use App\Support\FoundingCircleRegisterPresenter;
use App\Support\OrderPresenter;
use App\Support\PassportPresenter;
use App\Support\RefundSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OpsController extends Controller
{
    private const COMMUNITY_POSTS_PER_PAGE = 15;

    private const ORDERS_PER_PAGE_DEFAULT = 15;

    /** @var list<int> */
    private const ORDERS_PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public function orders(Request $request, string $locale, OrderPresenter $presenter): Response
    {
        $filters = $this->orderFilters($request);

        $orders = Order::query()
            ->with(['product', 'items.product', 'user:id,name,email', 'latestPayment'])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', "%{$search}%"));

                    if (ctype_digit($search)) {
                        $inner->orWhere('id', (int) $search);
                    } elseif (preg_match('/(?:MA-)?\d{0,4}-?0*(\d+)$/i', $search, $matches) === 1) {
                        $inner->orWhere('id', (int) $matches[1]);
                    }
                });
            })
            ->when(
                $filters['status'] !== null,
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(
                $filters['payment_status'] !== null,
                fn ($query) => $query->whereHas(
                    'latestPayment',
                    fn ($payment) => $payment->where('status', $filters['payment_status']),
                ),
            )
            ->latest()
            ->paginate($filters['per_page'])
            ->withQueryString()
            ->through(function (Order $order) use ($presenter): array {
                $summary = $presenter->summary($order);
                $payment = $order->latestPayment;

                return [
                    ...$summary,
                    'cancelled_by_customer' => $order->wasCancelledByCustomer(),
                    'product_name' => $order->items->map(fn ($item) => $item->product?->translated('name'))->filter()->implode(', ')
                        ?: ($order->product?->translated('name') ?? __('Product')),
                    'customer' => $order->name,
                    'customer_email' => $order->email,
                    'user_id' => $order->user_id,
                    'payment_status' => $payment !== null
                        ? (RefundSummary::orderLabel($order) ?? $presenter->paymentStatusLabel($payment->status))
                        : null,
                    'payment_status_key' => $payment?->status->value,
                ];
            });

        return Inertia::render('admin/orders/index', [
            'orders' => $orders,
            'filters' => [
                'search' => $filters['search'],
                'status' => $filters['status']?->value ?? '',
                'payment_status' => $filters['payment_status']?->value ?? '',
                'per_page' => $filters['per_page'],
            ],
            'statusOptions' => collect(OrderStatus::cases())
                ->map(fn (OrderStatus $status) => [
                    'value' => $status->value,
                    'label' => $presenter->statusLabel($status),
                ])
                ->values()
                ->all(),
            'paymentStatusOptions' => collect(PaymentStatus::cases())
                ->map(fn (PaymentStatus $status) => [
                    'value' => $status->value,
                    'label' => $presenter->paymentStatusLabel($status),
                ])
                ->values()
                ->all(),
            'perPageOptions' => self::ORDERS_PER_PAGE_OPTIONS,
        ]);
    }

    /**
     * @return array{search: string, status: OrderStatus|null, payment_status: PaymentStatus|null, per_page: int}
     */
    private function orderFilters(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $statusValue = trim((string) $request->query('status', ''));
        $paymentStatusValue = trim((string) $request->query('payment_status', ''));
        $perPage = (int) $request->query('per_page', self::ORDERS_PER_PAGE_DEFAULT);

        if (! in_array($perPage, self::ORDERS_PER_PAGE_OPTIONS, true)) {
            $perPage = self::ORDERS_PER_PAGE_DEFAULT;
        }

        return [
            'search' => $search,
            'status' => OrderStatus::tryFrom($statusValue),
            'payment_status' => PaymentStatus::tryFrom($paymentStatusValue),
            'per_page' => $perPage,
        ];
    }

    public function orderShow(Request $request, string $locale, Order $order, OrderPresenter $presenter): Response
    {
        $detail = $presenter->detail($order);
        $detail['customer'] = $order->name;
        $detail['user_id'] = $order->user_id;

        return Inertia::render('admin/orders/show', [
            'order' => $detail,
            'carriers' => Carrier::options(),
        ]);
    }

    public function updateOrderStatus(
        Request $request,
        string $locale,
        Order $order,
        OrderStatusService $statusService,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', 'in:processing,shipped,delivered,refunded,canceled'],
            'message' => ['required', 'string', 'max:2000'],
            ...self::trackingRules(),
        ]);

        $status = OrderStatus::from($data['status']);

        try {
            $statusService->transition(
                $order,
                $status,
                $data['message'],
                $request->user(),
                self::trackingFrom($data),
            );
        } catch (ApiErrorException) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Stripe refund failed. Please try again.'),
            ]);

            return back();
        } catch (ValidationException $exception) {
            throw $exception;
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Order status updated.')]);

        return back();
    }

    public function updateTracking(
        Request $request,
        string $locale,
        Order $order,
        OrderStatusService $statusService,
    ): RedirectResponse {
        $data = $request->validate([
            ...self::trackingRules(),
            'carrier' => ['required', 'string', 'max:120'],
            'tracking_number' => ['required', 'string', 'max:120'],
            'notify' => ['sometimes', 'boolean'],
        ]);

        $statusService->updateTracking($order, self::trackingFrom($data), $request->boolean('notify'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tracking updated.')]);

        return back();
    }

    /**
     * @return array<string, list<string>>
     */
    private static function trackingRules(): array
    {
        return [
            'carrier' => ['nullable', 'required_with:tracking_number', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url:https', 'max:500'],
        ];
    }

    /**
     * A link typed by hand only counts for a carrier we cannot link to ourselves.
     *
     * @param  array<string, mixed>  $data
     * @return array{carrier: string|null, tracking_number: string|null, tracking_url: string|null}
     */
    private static function trackingFrom(array $data): array
    {
        $carrier = trim((string) ($data['carrier'] ?? ''));
        $number = trim((string) ($data['tracking_number'] ?? ''));

        if ($number === '') {
            return ['carrier' => null, 'tracking_number' => null, 'tracking_url' => null];
        }

        $known = Carrier::key($carrier);

        return [
            'carrier' => $known ?? $carrier,
            'tracking_number' => $number,
            'tracking_url' => $known === null ? ($data['tracking_url'] ?? null) : null,
        ];
    }

    public function updateDeliveredOn(Request $request, string $locale, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'delivered_on' => ['required', 'date'],
        ]);

        $order->fill([
            'delivered_on' => $validated['delivered_on'],
            'delivered_at' => $order->delivered_at ?? now(),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Delivery date updated.')]);

        return back();
    }

    public function community(Request $request, string $locale): Response
    {
        $filters = $this->communityFilters($request);
        $userId = $request->user()?->id;

        $items = CommunityReport::query()
            ->with(['post', 'reporter'])
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn (CommunityReport $report) => [
                'id' => (string) $report->id,
                'post_id' => $report->community_post_id,
                'reporter' => $report->reporter->name,
                'reason' => $report->reason,
                'status' => $report->status,
            ]);

        $posts = CommunityPost::query()
            ->with(['author', 'translations'])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($inner) use ($search): void {
                    $inner->where('content', 'like', "%{$search}%")
                        ->orWhereHas('author', fn ($author) => $author->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($filters['status'] !== '', fn ($query) => $query->where('status', $filters['status']))
            ->when($filters['type'] === 'official', fn ($query) => $query->where('is_official', true))
            ->when($filters['type'] === 'member', fn ($query) => $query->where('is_official', false))
            ->latest()
            ->paginate(self::COMMUNITY_POSTS_PER_PAGE)
            ->withQueryString()
            ->through(fn (CommunityPost $post) => $this->communityPostRow($post, $userId));

        return Inertia::render('admin/community/index', [
            'items' => $items,
            'posts' => $posts,
            'filters' => $filters,
            'locales' => config('maison.locales'),
        ]);
    }

    public function storeOfficialPost(Request $request, string $locale): RedirectResponse
    {
        $data = $request->validate([
            'content' => ['required', 'string', 'max:2000'],
        ]);

        CommunityPost::query()->create([
            'author_id' => $request->user()->id,
            'content' => $data['content'],
            'is_official' => true,
            'status' => 'published',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Official post published.')]);

        return back();
    }

    public function hideCommunityPost(Request $request, string $locale, CommunityPost $communityPost): RedirectResponse
    {
        $communityPost->update([
            'status' => 'hidden',
            'hidden_at' => now(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post hidden.')]);

        return back();
    }

    public function resolveCommunityReport(
        ResolveCommunityReportRequest $request,
        string $locale,
        CommunityReport $communityReport,
    ): RedirectResponse {
        $communityReport->update([
            'status' => $request->validated('status'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Report updated.')]);

        return back();
    }

    public function circle(Request $request, string $locale, PassportPresenter $passport): Response
    {
        $members = User::query()
            ->role(RoleEnum::FOUNDING_CIRCLE->value)
            ->get()
            ->map(fn (User $user) => $this->circleMemberPayload($user, $passport));

        return Inertia::render('admin/circle/index', [
            'members' => $members,
        ]);
    }

    public function circleRegister(Request $request, string $locale, FoundingCircleRegisterPresenter $presenter): Response
    {
        $status = $request->string('status')->toString();
        $status = in_array($status, ['inscribed', 'reserved', 'returning', 'available', 'archive'], true) ? $status : 'all';
        $entries = $presenter->adminLedger($request->string('search')->toString() ?: null);

        if ($status !== 'all') {
            $entries = array_values(array_filter(
                $entries,
                fn (array $row): bool => $row['state'] === $status,
            ));
        }

        return Inertia::render('admin/circle/register', [
            'entries' => $entries,
            'filters' => [
                'search' => $request->string('search')->toString(),
                'status' => $status,
            ],
        ]);
    }

    public function exportCircleRegister(FoundingCircleRegisterPresenter $presenter): StreamedResponse
    {
        $rows = $presenter->adminLedger();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['number', 'state', 'name', 'email', 'visibility', 'consent_at', 'hidden']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['number'],
                    $row['state'],
                    $row['member_name'],
                    $row['email'],
                    $row['visibility'],
                    $row['consent_at'],
                    $row['hidden'] ? '1' : '0',
                ]);
            }

            fclose($handle);
        }, 'founding-circle-register.csv', [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function updateCircleRegisterNumber(
        UpdateCircleRegisterNumberRequest $request,
        string $locale,
        FoundingCircleRegisterEntry $entry,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $registrar->changeNumber($entry, (int) $request->validated('edition_number'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Number updated.')]);

        return back();
    }

    public function hideCircleRegisterEntry(
        Request $request,
        string $locale,
        FoundingCircleRegisterEntry $entry,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $registrar->setHidden($entry, $request->boolean('hidden', true));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Register listing updated.')]);

        return back();
    }

    public function markCircleRegisterReturning(
        string $locale,
        FoundingCircleRegisterEntry $entry,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $entry->loadMissing('order');

        abort_if($entry->order === null, 422, __('No order is linked to this place.'));

        $registrar->markReturningForOrder($entry->order);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Place marked as returning.')]);

        return back();
    }

    public function markCircleRegisterRefunded(
        string $locale,
        FoundingCircleRegisterEntry $entry,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $entry->loadMissing('order');

        abort_if($entry->order === null, 422, __('No order is linked to this place.'));

        $registrar->releaseForOrder($entry->order);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Place released after return/refund.')]);

        return back();
    }

    public function circleShow(Request $request, string $locale, User $member, PassportPresenter $passport): Response
    {
        return Inertia::render('admin/circle/show', [
            'member' => [
                ...$this->circleMemberPayload($member, $passport),
                'benefits' => [__('Digital Heritage Passport'), __('Founding Circle card')],
            ],
        ]);
    }

    public function assignCircleMember(
        AssignCircleMemberRequest $request,
        string $locale,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $user = $this->resolveCircleUser($request);
        $editionNumber = (int) $request->validated('edition_number');

        if ($request->boolean('replace')) {
            $occupant = FoundingCircleRegisterEntry::query()
                ->where('edition_number', $editionNumber)
                ->where('user_id', '!=', $user->id)
                ->with('user')
                ->first();

            if ($occupant?->user !== null) {
                $registrar->releaseMember($occupant->user);
            }
        }

        $registrar->assign($user, $editionNumber);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member added to Founding Circle.')]);

        return back();
    }

    public function removeCircleMember(
        Request $request,
        string $locale,
        User $member,
        FoundingCircleRegistrar $registrar,
    ): RedirectResponse {
        $registrar->releaseMember($member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Member removed from Founding Circle.')]);

        return back();
    }

    public function heritage(Request $request, string $locale, EditionInventory $inventory, ProductController $products): Response
    {
        $id = $request->integer('product');
        $product = $id > 0
            ? Product::query()->where('type', ProductType::LimitedEdition)->find($id)
            : Product::founding();

        $product ??= Product::founding();

        abort_if($product === null, 404);

        return $products->renderInventory($request, $product, $inventory);
    }

    public function updateHeritageProduct(
        UpdateHeritageProductRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        $product->update($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Edition product updated.'),
        ]);

        return back();
    }

    /**
     * @return array{id: string, name: string, email: string, edition: string|null, status: string, joined_at: string|null}
     */
    private function circleMemberPayload(User $user, PassportPresenter $passport): array
    {
        $order = $passport->heritageOrder($user);
        $registerEntry = FoundingCircleRegisterEntry::query()
            ->where('user_id', $user->id)
            ->first();
        $editionNumber = $order?->edition_number ?? $registerEntry?->edition_number;

        return [
            'id' => (string) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'edition' => $editionNumber !== null
                ? (string) (int) $editionNumber
                : null,
            'status' => $order !== null || $registerEntry !== null ? 'Active' : 'Reserved',
            'joined_at' => ($order?->created_at ?? $registerEntry?->joined_at)?->toDateString(),
        ];
    }

    private function resolveCircleUser(AssignCircleMemberRequest $request): User
    {
        $data = $request->validated();

        if (! empty($data['user_id'])) {
            return User::query()->findOrFail($data['user_id']);
        }

        return User::query()->where('email', $data['email'])->firstOrFail();
    }

    /**
     * @return array{search: string, status: string, type: string}
     */
    private function communityFilters(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('type', ''));

        if (! in_array($status, ['published', 'hidden'], true)) {
            $status = '';
        }

        if (! in_array($type, ['official', 'member'], true)) {
            $type = '';
        }

        return [
            'search' => $search,
            'status' => $status,
            'type' => $type,
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     author: string,
     *     author_id: string,
     *     content: string,
     *     excerpt: string,
     *     is_truncated: bool,
     *     is_official: bool,
     *     status: string,
     *     can_edit: bool,
     *     created_at: string|null,
     *     translations: array<string, array{content: string}>,
     *     translationStatus: array<string, array{content: bool}>
     * }
     */
    private function communityPostRow(CommunityPost $post, ?int $userId): array
    {
        $sourceContent = $post->content;
        $displayContent = $post->translated('content');

        return [
            'id' => (string) $post->id,
            'author' => $post->author->name,
            'author_id' => (string) $post->author_id,
            'content' => $sourceContent,
            'excerpt' => CommunityPostPresenter::excerpt($displayContent),
            'is_truncated' => CommunityPostPresenter::isTruncated($displayContent),
            'is_official' => $post->is_official,
            'status' => $post->status,
            'can_edit' => $userId !== null && $post->author_id === $userId,
            'created_at' => $post->created_at?->toIso8601String(),
            'translations' => $this->communityPostTranslationBundle($post),
            'translationStatus' => $this->communityPostTranslationStatus($post),
        ];
    }

    /**
     * @return array<string, array{content: string}>
     */
    private function communityPostTranslationBundle(CommunityPost $post): array
    {
        $bundle = [];

        foreach (config('maison.locales') as $targetLocale) {
            $bundle[$targetLocale] = [
                'content' => $post->translated('content', $targetLocale),
            ];
        }

        return $bundle;
    }

    /**
     * @return array<string, array{content: bool}>
     */
    private function communityPostTranslationStatus(CommunityPost $post): array
    {
        $post->loadMissing('translations');

        $status = [];

        foreach (config('maison.locales') as $targetLocale) {
            $status[$targetLocale] = [
                'content' => $post->translations->contains(
                    fn ($translation): bool => $translation->locale === $targetLocale
                        && $translation->column === 'content',
                ),
            ];
        }

        return $status;
    }
}
