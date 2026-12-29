@component('emails.layouts.maison', [
    'title' => __('Your return was cancelled'),
    'logoUrl' => $logoUrl,
])
    <p style="margin:0 0 16px;">
        {{ __('Hello :name,', ['name' => $orderReturn->user?->first_name ?: $orderReturn->order?->name ?: __('customer')]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('Return :rma for order :order has been cancelled. You keep your items and nothing is refunded.', [
            'rma' => $orderReturn->number,
            'order' => $orderReturn->order?->reference() ?? '',
        ]) }}
    </p>
    <p style="margin:0;">
        {{ __('Any questions? Just reply to this email.') }}
    </p>
@endcomponent
