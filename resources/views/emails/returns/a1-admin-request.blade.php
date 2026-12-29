@component('emails.layouts.maison', [
    'title' => __('New return request'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $adminUrl,
    'ctaLabel' => __('Open in admin'),
])
    <p style="margin:0 0 8px;">{{ __('Return number') }}: <strong>{{ $orderReturn->number }}</strong></p>
    <p style="margin:0 0 8px;">{{ __('Order') }}: {{ $orderReturn->order?->reference() }}</p>
    <p style="margin:0 0 8px;">{{ __('Customer') }}: {{ $orderReturn->user?->name ?? $orderReturn->order?->name }}</p>
    <p style="margin:0 0 8px;">
        {{ __('Items') }}:
        {{ $orderReturn->items->map(fn ($item) => $item->product?->defaultLocaleName().($item->quantity > 1 ? ' × '.$item->quantity : ''))->filter()->implode(', ') ?: ($orderReturn->order?->product?->defaultLocaleName() ?? '—') }}
    </p>
    <p style="margin:0 0 8px;">
        {{ __('Reason') }}: {{ $orderReturn->reason !== null ? __($orderReturn->reason->label()) : '—' }}
    </p>
    <p style="margin:0;">
        {{ __('Refund by') }}: {{ $orderReturn->refund_due_by?->toDateString() }}
    </p>
@endcomponent
