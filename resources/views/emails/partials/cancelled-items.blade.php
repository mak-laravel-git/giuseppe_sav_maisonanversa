{{-- The lines of a cancelled order. The numbers are free again, so they come from the cancellation. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    @foreach ($order->items as $item)
        <tr>
            <td align="left" style="padding:6px 0;border-bottom:1px solid #E8DFD4;text-align:left;">
                {{ $item->displayName() }}
                @if ($order->cancelledEditionOf($item) !== null)
                    <span style="color:#8A7D72;">— {{ __('Nº :number', ['number' => str_pad((string) $order->cancelledEditionOf($item), 3, '0', STR_PAD_LEFT)]) }}</span>
                @endif
                @if ($item->quantity > 1)
                    <span style="color:#8A7D72;">× {{ $item->quantity }}</span>
                @endif
                @include('emails.partials.order-item-bundle', ['contents' => $item->bundleComposition()])
            </td>
        </tr>
    @endforeach
</table>
