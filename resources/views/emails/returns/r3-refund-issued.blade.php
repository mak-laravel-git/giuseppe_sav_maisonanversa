@component('emails.layouts.maison', [
    'title' => __('Your refund'),
    'logoUrl' => $logoUrl,
])
    <p style="margin:0 0 16px;">
        {{ __('Hello :name,', ['name' => $orderReturn->user?->first_name ?: $orderReturn->order?->name ?: __('customer')]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('We have refunded :amount to your original payment method. Depending on your bank, it takes 5 to 10 business days to appear.', [
            'amount' => $refund['refunded'] ?? \App\Support\Money::display((string) $orderReturn->refund_amount),
        ]) }}
    </p>
    @if ($orderReturn->items->isNotEmpty())
        @include('emails.partials.return-items', ['orderReturn' => $orderReturn, 'heading' => __('Returned items')])
    @endif
    @if (($refund['kind'] ?? null) === 'deduction')
        @include('emails.partials.refund-breakdown', ['refund' => $refund])
    @endif
    <p style="margin:0;">
        {{ __('Thank you for your trust. We hope to welcome you back to the House.') }}
    </p>
@endcomponent
