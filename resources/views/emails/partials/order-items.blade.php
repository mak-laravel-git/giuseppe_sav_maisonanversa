{{-- The lines of a group order: product, edition number, quantity and price. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    @foreach ($order->items as $item)
        @php
            $bundleContents = $item->bundleComposition();
        @endphp
        <tr>
            <td align="left" style="padding:6px 0;border-bottom:1px solid #E8DFD4;text-align:left;">
                {{ $item->displayName() }}
                @if ($item->edition_number !== null)
                    <span style="color:#8A7D72;">— {{ __('Nº :number', ['number' => str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)]) }}</span>
                @endif
                @if ($item->displaySku() !== null)
                    <span style="color:#8A7D72;">— {{ __('SKU') }}: {{ $item->displaySku() }}</span>
                @endif
                @if ($item->quantity > 1)
                    <span style="color:#8A7D72;">× {{ $item->quantity }}</span>
                @endif
                @include('emails.partials.order-item-bundle', ['contents' => $bundleContents])
            </td>
            <td align="right" style="padding:6px 0;border-bottom:1px solid #E8DFD4;white-space:nowrap;vertical-align:top;">
                {{ \App\Support\Money::display(number_format((float) $item->unit_amount * $item->quantity, 2, '.', '')) }}
            </td>
        </tr>
    @endforeach
    <tr>
        <td align="left" style="padding:8px 0;text-align:left;"><strong style="color:#291C18;">{{ __('Total') }}</strong></td>
        <td align="right" style="padding:8px 0;"><strong style="color:#291C18;">{{ \App\Support\Money::display((string) $order->amount) }}</strong></td>
    </tr>
</table>
