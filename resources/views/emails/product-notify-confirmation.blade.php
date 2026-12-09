@component('emails.layouts.maison', [
    'title' => __('We will let you know'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $homeUrl,
    'ctaLabel' => __('Visit the house'),
])
    <p style="margin:0 0 16px;">
        {{ __('We will send you one email as soon as :product is available.', ['product' => $productName]) }}
    </p>
    <p style="margin:0;font-size:12px;color:#8A7D72;">
        <a href="{{ $unsubscribeUrl }}" style="color:#8D705A;">{{ __('Do not notify me about this product') }}</a>
    </p>
@endcomponent
