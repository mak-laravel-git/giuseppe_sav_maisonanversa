{{-- The lines of a cancelled order. The numbers are free again, so they come from the cancellation. --}}
<ul style="margin:0 0 16px;padding-left:18px;list-style-position:inside;">
    @foreach ($order->items as $item)
        <li>
            {{ $item->displayName() }}@if ($order->cancelledEditionOf($item) !== null) — {{ __('Nº :number', ['number' => str_pad((string) $order->cancelledEditionOf($item), 3, '0', STR_PAD_LEFT)]) }}@endif @if ($item->quantity > 1) × {{ $item->quantity }}@endif

            @include('emails.partials.order-item-bundle', ['contents' => $item->bundleComposition()])
        </li>
    @endforeach
</ul>
