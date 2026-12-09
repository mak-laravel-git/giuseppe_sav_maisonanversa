{{-- The lines of a group order: product, edition number, quantity and price. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    @foreach ($order->items as $item)
        <tr>
            <td style="padding:6px 0;border-bottom:1px solid #E8DFD4;">
                {{ $item->product?->translated('name', $locale) ?? __('Product') }}
                @if ($item->edition_number !== null)
                    <span style="color:#8A7D72;">— {{ __('Nº :number', ['number' => str_pad((string) $item->edition_number, 3, '0', STR_PAD_LEFT)]) }}</span>
                @endif
                @if ($item->quantity > 1)
                    <span style="color:#8A7D72;">× {{ $item->quantity }}</span>
                @endif
            </td>
            <td align="right" style="padding:6px 0;border-bottom:1px solid #E8DFD4;white-space:nowrap;">
                {{ \App\Support\Money::format(number_format((float) $item->unit_amount * $item->quantity, 2, '.', '')) }} €
            </td>
        </tr>
    @endforeach
    <tr>
        <td style="padding:8px 0;"><strong style="color:#291C18;">{{ __('Total') }}</strong></td>
        <td align="right" style="padding:8px 0;"><strong style="color:#291C18;">{{ \App\Support\Money::format((string) $order->amount) }} €</strong></td>
    </tr>
</table>
