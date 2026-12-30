@component('emails.layouts.maison', [
    'title' => __('Your order has been cancelled'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $orderUrl,
    'ctaLabel' => __('View order'),
])
    <p style="margin:0 0 16px;">
        {{ __('Hello :name,', ['name' => $order->name ?: __('customer')]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('We have cancelled your order :reference, as you asked.', ['reference' => $order->reference()]) }}
    </p>

    @include('emails.partials.cancelled-items', ['order' => $order])

    <p style="margin:0 0 16px;">
        {{ __('We have refunded :amount to your original payment method. Depending on your bank, it takes 5 to 10 business days to appear.', [
            'amount' => \App\Support\Money::display((string) $order->amount),
        ]) }}
    </p>
    <p style="margin:0;">
        {{ __('Any questions? Just reply to this email.') }}
    </p>
@endcomponent
