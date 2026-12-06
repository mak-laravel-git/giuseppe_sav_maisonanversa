@component('emails.layouts.maison', [
    'title' => __('New request'),
    'logoUrl' => $logoUrl,
])
    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Type') }}:</strong>
        {{ __($inquiry->type->label()) }}
    </p>

    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Name') }}:</strong>
        {{ $inquiry->name }}
    </p>

    <p style="margin:0 0 12px;">
        <strong style="color:#291C18;">{{ __('Email') }}:</strong>
        {{ $inquiry->email }}
    </p>

    @if (filled($inquiry->phone))
        <p style="margin:0 0 12px;">
            <strong style="color:#291C18;">{{ __('Phone') }}:</strong>
            {{ $inquiry->phone }}
        </p>
    @endif

    @if ($inquiry->topic !== null)
        <p style="margin:0 0 12px;">
            <strong style="color:#291C18;">{{ __('Subject') }}:</strong>
            {{ __($inquiry->topic->label()) }}
        </p>
    @elseif (filled($inquiry->subject))
        <p style="margin:0 0 12px;">
            <strong style="color:#291C18;">{{ __('Subject') }}:</strong>
            {{ $inquiry->subject }}
        </p>
    @endif

    <p style="margin:0 0 16px;">
        <strong style="color:#291C18;">{{ __('Visitor language') }}:</strong>
        {{ strtoupper($inquiry->locale) }}
    </p>

    @if (filled($inquiry->message))
        <p style="margin:0 0 16px;color:#8A7D72;font-size:14px;white-space:pre-line;">
            {{ $inquiry->message }}
        </p>
    @endif

    @if (! empty($inquiry->meta))
        @php
            $metaLabels = ['order_number' => __('Order number')];
        @endphp
        @foreach ($inquiry->meta as $key => $value)
            <p style="margin:0 0 8px;">
                <strong style="color:#291C18;">{{ $metaLabels[$key] ?? $key }}:</strong>
                {{ is_scalar($value) ? $value : json_encode($value) }}
            </p>
        @endforeach
    @endif
@endcomponent
