@component('emails.layouts.maison', [
    'title' => __('Maison Anversa test email'),
    'logoUrl' => $logoUrl,
])
    <p style="margin:0;">
        {{ __('This address is set up correctly to receive notifications from the website.') }}
    </p>
@endcomponent
