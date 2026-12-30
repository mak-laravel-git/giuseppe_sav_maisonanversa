@component('emails.layouts.maison', [
    'title' => __('Returns needing attention'),
    'logoUrl' => $logoUrl,
    'ctaUrl' => $indexUrl,
    'ctaLabel' => __('Open returns'),
])
    @foreach ($rows as $row)
        <p style="margin:0 0 12px;">
            <strong>{{ $row['number'] }}</strong>
            · {{ __('Order') }} {{ $row['order'] }}
            · {{ __($row['reason']) }}
            · {{ __('Refund by') }} {{ $row['due'] }}
        </p>
    @endforeach
@endcomponent
