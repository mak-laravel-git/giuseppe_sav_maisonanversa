<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Contracts\View\View;

/**
 * The packing slip for an order, as a page staff print and put in the parcel.
 * It never carries a price, so the same slip serves a gift: what is in the parcel,
 * who it goes to and, for a gift, the member's message for the card.
 */
class OrderPackingSlipController extends Controller
{
    public function __invoke(string $locale, Order $order): View
    {
        $order->loadMissing(['items.product']);

        $lines = $order->items
            ->map(fn (OrderItem $item): array => [
                'name' => $item->displayName(),
                'sku' => $item->displaySku(),
                'subtitle' => trim((string) ($item->product?->translated('hero_eyebrow') ?: $item->product?->translated('eyebrow'))),
                'edition_number' => $item->edition_number !== null
                    ? str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)
                    : null,
                'quantity' => (int) $item->quantity,
                'bundle_contents' => $item->bundleComposition(),
            ])
            ->values()
            ->all();

        return view('admin.packing-slip', [
            'reference' => $order->reference(),
            'date' => $order->created_at?->timezone(config('app.timezone'))->format('d-m-Y') ?? '',
            'name' => $order->name,
            'phone' => $order->phone,
            'shipping' => $order->shippingAddress(),
            'lines' => $lines,
            'isGift' => (bool) $order->gift_wrap,
            'giftMessage' => filled($order->gift_message) ? (string) $order->gift_message : null,
        ]);
    }
}
