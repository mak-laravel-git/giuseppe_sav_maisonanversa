@component('emails.layouts.maison', [
    'title' => __('Order cancelled by customer'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $adminUrl,
    'ctaLabel' => __('Open in admin'),
])
    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Reference') }}:</strong>
        {{ $order->reference() }}
    </p>
    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Customer') }}:</strong>
        {{ $order->name }} ({{ $order->email }})
    </p>

    @include('emails.partials.cancelled-items', ['order' => $order])

    <p style="margin:0 0 16px;">
        <strong style="color:#291C18;">{{ __('Refunded') }}:</strong>
        {{ \App\Support\Money::display((string) $order->amount) }}
    </p>
    <p style="margin:0;">
        {{ __('The refund was sent through Stripe automatically, and the stock and edition numbers are available again. You do not need to do anything.') }}
    </p>
@endcomponent
