@component('emails.layouts.maison', [
    'title' => __(':product is now available', ['product' => $productName]),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $productUrl,
    'ctaLabel' => __('View the product'),
])
    <p style="margin:0;">
        {{ __('You asked us to let you know. :product can be ordered now.', ['product' => $productName]) }}
    </p>
@endcomponent
