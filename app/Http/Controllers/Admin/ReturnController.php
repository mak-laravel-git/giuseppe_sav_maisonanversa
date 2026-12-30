<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Services\Returns\ReturnService;
use App\Support\Carrier;
use App\Support\Money;
use App\Support\RefundSummary;
use App\Support\ReturnAddress;
use App\Support\ReturnLines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;

class ReturnController extends Controller
{
    private const CANCELLATIONS_SHOWN = 20;

    public function index(Request $request): Response
    {
        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());
        $urgencyDays = (int) config('maison.returns.urgency_days');

        $returns = OrderReturn::query()
            ->with(['order.product', 'order.items', 'user', 'items.product'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('number', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($order) => $order->where('email', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%"))
                        ->orWhereHas('user', fn ($user) => $user->where('email', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%"));
                });
            })
            ->latest('requested_at')
            ->paginate((int) $request->integer('per_page', 20))
            ->withQueryString()
            ->through(fn (OrderReturn $return): array => $this->listRow($return, $urgencyDays));

        return Inertia::render('admin/returns/index', [
            'returns' => $returns,
            'cancellations' => $this->cancellations($search),
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'statuses' => collect(ReturnStatus::cases())->map(fn (ReturnStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ])->values(),
        ]);
    }

    public function show(string $locale, OrderReturn $orderReturn): Response
    {
        $orderReturn->load(['order.product', 'user', 'items.product', 'photos', 'events.user']);

        return Inertia::render('admin/returns/show', [
            'return' => $this->detail($orderReturn),
        ]);
    }

    public function approve(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate([
            'expected_refund_amount' => ['nullable', 'numeric', 'min:0.01'],
            'deduction_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $returns->approve(
            $orderReturn,
            $request->user(),
            isset($data['expected_refund_amount']) ? (string) $data['expected_refund_amount'] : null,
            $data['deduction_reason'] ?? null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Return approved.')]);

        return back();
    }

    public function markReceived(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $returns->markReceived($orderReturn, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Marked as received.')]);

        return back();
    }

    public function refundFull(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $orderReturn->loadMissing('order');
        $maxAmount = (string) ($orderReturn->order?->amount ?? '0');

        $data = $request->validate([
            'refund_amount' => ['nullable', 'numeric', 'min:0.01', 'max:'.$maxAmount],
            'deduction_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $returns->refundFull(
                $orderReturn,
                $request->user(),
                isset($data['refund_amount']) ? (string) $data['refund_amount'] : null,
                $data['deduction_reason'] ?? null,
            );
        } catch (ApiErrorException $exception) {
            return $this->stripeRefundFailed($exception);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund completed.')]);

        return back();
    }

    public function refundPartial(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $orderReturn->loadMissing('order');
        $maxAmount = (string) ($orderReturn->expected_refund_amount ?? $orderReturn->order?->amount ?? '0');

        $data = $request->validate([
            'refund_amount' => ['required', 'numeric', 'min:0.01', 'max:'.$maxAmount],
            'refund_reason' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $returns->refundPartial(
                $orderReturn,
                $request->user(),
                (string) $data['refund_amount'],
                $data['refund_reason'],
            );
        } catch (ApiErrorException $exception) {
            return $this->stripeRefundFailed($exception);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Partial refund issued.')]);

        return back();
    }

    public function decline(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate([
            'refund_reason' => ['required', 'string', 'max:2000'],
        ]);

        $returns->decline($orderReturn, $request->user(), $data['refund_reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Return declined.')]);

        return back();
    }

    public function note(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $returns->addNote($orderReturn, $request->user(), $data['note']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Note added.')]);

        return back();
    }

    public function tracking(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $data = $request->validate([
            'carrier' => ['required', 'string', 'max:120'],
            'tracking_number' => ['required', 'string', 'max:120'],
        ]);

        $returns->addTracking($orderReturn, $request->user(), $data['carrier'], $data['tracking_number']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Tracking updated.')]);

        return back();
    }

    public function extendDeadline(Request $request, string $locale, OrderReturn $orderReturn): RedirectResponse
    {
        $data = $request->validate([
            'return_deadline_at' => ['required', 'date', 'after:today'],
        ]);

        /** @var Order $order */
        $order = $orderReturn->order()->firstOrFail();
        $order->fill([
            'return_deadline_at' => $data['return_deadline_at'],
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Return window extended.')]);

        return back();
    }

    public function cancel(Request $request, string $locale, OrderReturn $orderReturn, ReturnService $returns): RedirectResponse
    {
        $returns->cancel($orderReturn, $request->user(), 'Cancelled by administrator.');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Return cancelled.')]);

        return back();
    }

    private function stripeRefundFailed(ApiErrorException $exception): RedirectResponse
    {
        report($exception);

        Inertia::flash('toast', [
            'type' => 'error',
            'message' => __('Stripe refund failed. Please try again.'),
        ]);

        return back();
    }

    /**
     * The latest orders that customers cancelled before shipping. They were refunded
     * at once and never become a return, so they are listed apart.
     *
     * @return list<array<string, mixed>>
     */
    private function cancellations(string $search): array
    {
        return Order::query()
            ->with('items.product')
            ->whereNotNull('customer_cancelled_at')
            ->where('status', OrderStatus::Refunded)
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('email', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")))
            ->latest('customer_cancelled_at')
            ->limit(self::CANCELLATIONS_SHOWN)
            ->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'reference' => $order->reference(),
                'customer' => $order->name,
                'items' => $order->items
                    ->map(function (OrderItem $item) use ($order): string {
                        $number = $order->cancelledEditionOf($item);

                        return $item->displayName().($number !== null
                            ? ' — '.__('Nº :number', ['number' => str_pad((string) $number, 3, '0', STR_PAD_LEFT)])
                            : '');
                    })
                    ->all(),
                'amount' => Money::display((string) $order->amount),
                'cancelled_at' => $order->customer_cancelled_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function listRow(OrderReturn $return, int $urgencyDays): array
    {
        $dueSoon = $return->refund_due_by !== null
            && $return->refund_due_by->lessThanOrEqualTo(now()->addDays($urgencyDays));

        return [
            'id' => $return->id,
            'number' => $return->number,
            'status' => $return->status->value,
            'status_label' => RefundSummary::returnStatusLabel($return),
            'customer' => $return->user?->name ?? $return->order?->name,
            'order_reference' => $return->order?->reference(),
            'items' => $return->items
                ->map(fn ($item) => $item->product?->defaultLocaleName())
                ->filter()
                ->values()
                ->whenEmpty(fn () => collect([$return->order?->product?->defaultLocaleName()])->filter()->values())
                ->values()
                ->all(),
            'requested_at' => $return->requested_at?->format('Y-m-d H:i'),
            'refund_due_by' => $return->refund_due_by?->toDateString(),
            'due_soon' => $dueSoon && $return->status->isOpen(),
            'maison_pays_return_shipping' => $return->maison_pays_return_shipping,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(OrderReturn $return): array
    {
        $urgencyDays = (int) config('maison.returns.urgency_days');
        $refund = RefundSummary::forReturn($return);
        $paid = RefundSummary::paidCents($return);
        $left = $return->order !== null ? RefundSummary::refundableCents($return->order) : 0;

        return [
            ...$this->listRow($return, $urgencyDays),
            'reason' => $return->reason?->label(),
            'comment' => $return->comment,
            'lines' => ReturnLines::for($return),
            'expected_refund_amount' => $return->expected_refund_amount,
            'refund' => $refund,
            // Plain decimals for the forms: what was paid for these items, and what
            // the order can still give back.
            'paid_amount' => $paid === null ? null : number_format($paid / 100, 2, '.', ''),
            'refundable_amount' => number_format($left / 100, 2, '.', ''),
            'refund_reason' => $return->refund_reason,
            'deduction_reason' => $return->deduction_reason,
            'tracking_url' => ReturnAddress::trackingUrl($return->carrier, $return->tracking_number),
            'carrier_label' => Carrier::label($return->carrier),
            'return_address_complete' => ReturnAddress::isComplete(),
            'stripe_refund_id' => $return->stripe_refund_id,
            'carrier' => $return->carrier,
            'tracking_number' => $return->tracking_number,
            'ship_by' => $return->ship_by?->toDateString(),
            'order_id' => $return->order_id,
            'order_deadline' => $return->order?->return_deadline_at?->toDateString(),
            'photos' => $return->photos->map(fn ($photo): array => [
                'id' => $photo->id,
                'url' => $photo->url(),
            ])->values(),
            'events' => $return->events->map(fn ($event): array => [
                'id' => $event->id,
                'from' => $event->from_status?->label(),
                'to' => $event->from_status !== $event->to_status && $event->to_status === $return->status && $refund !== null
                    ? RefundSummary::returnStatusLabel($return)
                    : $event->to_status->label(),
                // Returns completed before the reason was kept still say "Full refund".
                'note' => $event->to_status === ReturnStatus::Refunded && ($refund['kind'] ?? null) === 'deduction' && $event->from_status !== $event->to_status
                    ? ($refund['reason'] ?? 'Partial refund completed.')
                    : $event->note,
                'user' => $event->user?->name,
                'at' => $event->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            ])->values(),
            'payment_method' => __('Stripe'),
            'resolved_at' => $return->resolved_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
            'can_approve' => $return->status === ReturnStatus::Requested,
            'can_receive' => $return->status === ReturnStatus::InTransit,
            'can_refund' => in_array($return->status, [ReturnStatus::InTransit, ReturnStatus::Received], true),
            'can_decline' => $return->status->isOpen(),
            'can_cancel' => $return->status === ReturnStatus::Requested,
            'needs_refund_amount' => $return->expected_refund_amount === null
                && $return->items->contains(fn ($item): bool => $item->bundle_child_product_id !== null),
        ];
    }
}
