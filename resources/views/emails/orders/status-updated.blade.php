@component('emails.layouts.maison', [
    'title' => __('Order update'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $tracking['url'] ?? $homeUrl,
    'ctaLabel' => filled($tracking['url'] ?? null) ? __('Track your parcel') : __('Visit the house'),
])
    <p style="margin:0 0 16px;">
        {{ __('Your order :reference has been updated.', ['reference' => $order->reference()]) }}
    </p>

    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Status') }}:</strong>
        {{ $statusLabel }}
    </p>

    @if (filled($event->message))
        <p style="margin:0 0 16px;color:#8A7D72;font-size:14px;">
            {{ __($event->message) }}
        </p>
    @endif

    @if ($tracking !== null)
        <p style="margin:0 0 4px;">
            <strong style="color:#291C18;">{{ __('Carrier') }}:</strong>
            {{ $tracking['carrier'] }}
        </p>
        <p style="margin:0 0 16px;">
            <strong style="color:#291C18;">{{ __('Tracking number') }}:</strong>
            @if (filled($tracking['url']))
                <a href="{{ $tracking['url'] }}" style="color:#8A6A3B;">{{ $tracking['number'] }}</a>
            @else
                {{ $tracking['number'] }}
            @endif
        </p>
    @endif

    @if ($refundedAmount !== null)
        <p style="margin:0 0 16px;">
            {{ __('We have refunded :amount to your original payment method. Depending on your bank, it takes 5 to 10 business days to appear.', ['amount' => $refundedAmount]) }}
        </p>
    @endif

    @if ($order->items->count() > 1)
        @include('emails.partials.order-items', ['order' => $order, 'locale' => $order->locale])
    @else
        @include('emails.partials.order-item-bundle', ['contents' => $order->items->first()?->bundleComposition() ?? []])
    @endif

    @if ($order->items->count() <= 1 && $order->edition_number !== null)
        <p style="margin:0 0 16px;">
            <strong style="color:#291C18;">{{ __('Edition number') }}:</strong>
            {{ __('Nº :number', ['number' => str_pad((string) $order->edition_number, 3, '0', STR_PAD_LEFT)]) }}
        </p>
    @endif

    @if (! empty($returnsUrl))
        <p style="margin:0;">
            {{ __('Changed your mind? You can return within 14 days via your account.') }}
            <a href="{{ $returnsUrl }}" style="color:#8A6A3B;">{{ __('Start a return') }}</a>
        </p>
    @endif
@endcomponent
