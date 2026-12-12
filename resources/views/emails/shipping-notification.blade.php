@component('emails.layouts.maison', [
    'title' => __('Your edition is on its way'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $homeUrl,
    'ctaLabel' => __('Visit the house'),
])
    @if ($order->items->count() > 1)
        <p style="margin:0 0 16px;">
            {{ __('Your order has been shipped.') }}
        </p>

        @include('emails.partials.order-items', ['order' => $order, 'locale' => $order->locale])
    @elseif ($order->edition_number !== null)
        <p style="margin:0 0 16px;">
            {{ __('Heritage Nº 001 — Nº :number', ['number' => str_pad((string) $order->edition_number, 3, '0', STR_PAD_LEFT)]) }}
            {{ __('has been shipped.') }}
        </p>
    @else
        @php
            $soleItem = $order->items->first();
        @endphp
        <p style="margin:0 0 16px;">
            {{ __('Your order has been shipped.') }}
        </p>
        @include('emails.partials.order-item-bundle', ['contents' => $soleItem?->bundleComposition() ?? []])
    @endif

    <p style="margin:0 0 16px;">
        <strong style="color:#291C18;">{{ __('Reference') }}:</strong>
        {{ $order->reference() }}
    </p>

    <p style="margin:0;">
        {{ __('Changed your mind? You can return within 14 days via your account.') }}
        <a href="{{ $returnsUrl }}" style="color:#8A6A3B;">{{ __('Start a return') }}</a>
    </p>
@endcomponent
