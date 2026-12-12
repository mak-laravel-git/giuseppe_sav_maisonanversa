@component('emails.layouts.maison', [
    'title' => __('Keep your order in your Maison Anversa account'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $ctaUrl,
    'ctaLabel' => $ctaLabel,
])
    <p style="margin:0 0 16px;">
        {{ __('Thank you for your order :reference.', ['reference' => $reference]) }}
    </p>
    <p style="margin:0 0 16px;">
        {{ __('Open an account with this email address to follow your order, request a return and see your edition numbers in one place. If you already have an account with this email address, the link adds the order to it.') }}
    </p>
    <p style="margin:0;">
        {{ __('The link works once and stays valid for :days days. If you did not place this order, you can ignore this email.', ['days' => \App\Services\Checkout\GuestOrderClaims::LIFETIME_DAYS]) }}
    </p>
@endcomponent
