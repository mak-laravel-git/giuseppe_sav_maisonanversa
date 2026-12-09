@component('emails.layouts.maison', [
    'title' => __('New Notify Me signup'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $listUrl,
    'ctaLabel' => __('Open the list'),
])
    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Product') }}:</strong>
        {{ $productName }}
    </p>

    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Email') }}:</strong>
        {{ $email }}@if ($isMember) ({{ __('Member') }})@endif
    </p>

    <p style="margin:0;">
        <strong style="color:#291C18;">{{ __('People waiting') }}:</strong>
        {{ $waitingCount }}
    </p>
@endcomponent
