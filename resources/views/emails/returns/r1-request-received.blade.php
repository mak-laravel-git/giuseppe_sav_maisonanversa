@component('emails.layouts.maison', [
    'title' => __('Your return request'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $returnUrl,
    'ctaLabel' => __('View my return'),
])
    <p style="margin:0 0 16px;">
        {{ __('Hello :name,', ['name' => $orderReturn->user?->first_name ?: $orderReturn->order?->name ?: __('customer')]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('We have received your return request for order :order. Your return number is :rma.', [
            'order' => $orderReturn->order?->reference() ?? '',
            'rma' => $orderReturn->number,
        ]) }}
    </p>
    @if ($orderReturn->items->isNotEmpty())
        <p style="margin:0 0 6px;"><strong style="color:#291C18;">{{ __('Items to return') }}:</strong></p>
        <ul style="margin:0 0 16px;padding-left:18px;">
            @foreach ($orderReturn->items as $item)
                <li>
                    {{ $item->orderItem?->displayName() ?? $item->product?->translated('name', $orderReturn->order?->locale) ?? __('Product') }}@if ($item->quantity > 1) × {{ $item->quantity }}@endif
                    @include('emails.partials.order-item-bundle', ['contents' => $item->orderItem?->bundleComposition() ?? []])
                </li>
            @endforeach
        </ul>
    @endif
    <p style="margin:0 0 16px;">
        {{ __('Your request is waiting for approval. Once approved, you can ship the parcel and add tracking in your account.') }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('Ship the item within :days days to:', ['days' => $shipWithinDays]) }}
        <br>
        <strong style="color:#291C18;">{!! nl2br(e($returnAddress)) !!}</strong>
    </p>
    <p style="margin:0 0 16px;">
        {{ __('Include everything that came with it: box, Heritage Passport, cards and accessories. Put your return number on the parcel. The cost of return shipping is yours; we recommend an insured shipment with tracking. You can add your tracking number in your account.') }}
    </p>
    <p style="margin:0;">
        {{ __('Once we have received and checked your return, we refund you within :days days.', ['days' => $refundDueDays]) }}
    </p>
@endcomponent
