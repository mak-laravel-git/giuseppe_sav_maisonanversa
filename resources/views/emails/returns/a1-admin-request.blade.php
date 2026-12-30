@component('emails.layouts.maison', [
    'title' => __('New return request'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $adminUrl,
    'ctaLabel' => __('Open in admin'),
])
    <p style="margin:0 0 8px;">{{ __('Return number') }}: <strong>{{ $orderReturn->number }}</strong></p>
    <p style="margin:0 0 8px;">{{ __('Order') }}: {{ $orderReturn->order?->reference() }}</p>
    <p style="margin:0 0 8px;">{{ __('Customer') }}: {{ $orderReturn->user?->name ?? $orderReturn->order?->name }}</p>
    @if ($orderReturn->items->isNotEmpty())
        @include('emails.partials.return-items', ['orderReturn' => $orderReturn, 'heading' => __('Items')])
    @else
        <p style="margin:0 0 8px;">{{ __('Items') }}: {{ $orderReturn->order?->product?->translated('name') ?? '—' }}</p>
    @endif
    <p style="margin:0 0 8px;">
        {{ __('Reason') }}: {{ $orderReturn->reason !== null ? __($orderReturn->reason->label()) : '—' }}
    </p>
    @if (filled($orderReturn->comment))
        <p style="margin:0 0 8px;">{{ __('Comment from the customer') }}: {{ $orderReturn->comment }}</p>
    @endif
    <p style="margin:0;">
        {{ __('Refund by') }}: {{ $orderReturn->refund_due_by?->toDateString() }}
    </p>
@endcomponent
