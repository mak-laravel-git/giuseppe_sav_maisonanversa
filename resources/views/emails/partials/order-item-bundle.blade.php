{{-- Frozen Set children for one order line (from bundle_snapshot). --}}
@php
    $contents = $contents ?? [];
@endphp
@if (count($contents) > 0)
    <div style="margin:4px 0 12px;color:#8A7D72;font-size:13px;text-align:left;">
        <div style="letter-spacing:0.12em;text-transform:uppercase;font-size:11px;">{{ __('This set includes') }}</div>
        <ul style="margin:4px 0 0;padding-left:18px;text-align:left;">
            @foreach ($contents as $child)
                <li style="margin:0;padding:1px 0;">
                    {{ $child['name'] }} × {{ $child['quantity'] }}
                    @if (! empty($child['sku']))
                        · {{ __('SKU') }}: {{ $child['sku'] }}
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
