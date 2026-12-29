@component('emails.layouts.maison', [
    'title' => $heading,
    'logoUrl' => $logoUrl,
    'ctaUrl' => $adminUrl,
    'ctaLabel' => __('Open in admin'),
])
    <p style="margin:0 0 8px;">{{ __('Return number') }}: <strong>{{ $orderReturn->number }}</strong></p>
    <p style="margin:0 0 8px;">{{ __('Order') }}: {{ $orderReturn->order?->reference() }}</p>
    <p style="margin:0 0 8px;">{{ __('Customer') }}: {{ $orderReturn->user?->name ?? $orderReturn->order?->name }}</p>
    @if ($orderReturn->status === \App\Enums\ReturnStatus::InTransit)
        <p style="margin:0 0 8px;">{{ __('Carrier') }}: {{ $orderReturn->carrier }}</p>
        <p style="margin:0;">{{ __('Tracking number') }}: {{ $orderReturn->tracking_number }}</p>
    @endif
@endcomponent
