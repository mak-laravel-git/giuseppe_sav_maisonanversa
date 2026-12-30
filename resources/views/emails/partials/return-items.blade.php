{{-- The items of a return, one row each: product, edition number and quantity. --}}
<p style="margin:0 0 6px;text-align:left;"><strong style="color:#291C18;">{{ $heading ?? __('Items to return') }}:</strong></p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    @foreach ($orderReturn->items as $item)
        <tr>
            <td align="left" style="padding:6px 0;border-bottom:1px solid #E8DFD4;text-align:left;">
                {{ $item->bundle_child_name ?: ($item->orderItem?->displayName() ?? $item->product?->translated('name') ?? __('Product')) }}
                @if (filled($item->editionPiece?->edition_number))
                    <span style="color:#8A7D72;">— {{ __('Nº :number', ['number' => str_pad((string) $item->editionPiece->edition_number, 3, '0', STR_PAD_LEFT)]) }}</span>
                @endif
                @if ($item->quantity > 1)
                    <span style="color:#8A7D72;">× {{ $item->quantity }}</span>
                @endif
                @unless ($item->isBundleChild())
                    @include('emails.partials.order-item-bundle', ['contents' => $item->orderItem?->bundleComposition() ?? []])
                @endunless
            </td>
        </tr>
    @endforeach
</table>
