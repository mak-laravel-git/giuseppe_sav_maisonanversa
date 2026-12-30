@component('emails.layouts.maison', [
    'title' => __('Your return was approved'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $returnUrl,
    'ctaLabel' => __('View my return'),
])
    <p style="margin:0 0 16px;">
        {{ __('Hello :name,', ['name' => $orderReturn->user?->first_name ?: $orderReturn->order?->name ?: __('customer')]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('Good news — we approved your return :rma. You can now ship the parcel and add your tracking number in your account.', [
            'rma' => $orderReturn->number,
        ]) }}
    </p>
    @if ($orderReturn->items->isNotEmpty())
        @include('emails.partials.return-items', ['orderReturn' => $orderReturn])
    @endif
    <p style="margin:0 0 16px;">
        {{ __('Ship the item within :days days to:', ['days' => $shipWithinDays]) }}
        <br>
        <strong style="color:#291C18;">{!! nl2br(e($returnAddress)) !!}</strong>
    </p>
    <p style="margin:0;">
        {{ __('Include everything that came with it: box, Heritage Passport, cards and accessories. Put your return number on the parcel.') }}
    </p>
@endcomponent
