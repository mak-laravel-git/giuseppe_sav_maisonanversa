<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('Packing slip') }} · {{ $reference }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            font-family: Georgia, 'Times New Roman', serif;
            color: #1a1410;
            font-size: 12pt;
            line-height: 1.5;
            background: #fff;
        }
        .sheet { max-width: 720px; margin: 0 auto; }
        .toolbar { margin-bottom: 24px; text-align: right; }
        .toolbar button {
            font: inherit;
            font-size: 11pt;
            padding: 8px 18px;
            border: 1px solid #1a1410;
            background: #1a1410;
            color: #fff;
            cursor: pointer;
        }
        .masthead { border-bottom: 1.5pt solid #c4a35a; padding-bottom: 10pt; margin-bottom: 20pt; }
        .eyebrow { font-size: 8pt; letter-spacing: 0.22em; text-transform: uppercase; color: #8a7340; margin: 0 0 4pt; }
        h1 { font-size: 22pt; font-weight: normal; margin: 0; }
        .meta { margin-top: 6pt; font-size: 10pt; color: #5a5048; }
        h2 { font-size: 8pt; letter-spacing: 0.2em; text-transform: uppercase; color: #8a7340; font-weight: normal; margin: 0 0 6pt; }
        .block { margin-bottom: 20pt; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 8pt; letter-spacing: 0.16em; text-transform: uppercase; color: #8a7340; font-weight: normal; padding: 0 0 6pt; border-bottom: 0.75pt solid #c4a35a; }
        td { padding: 8pt 0; border-bottom: 0.5pt solid #e5dcc8; vertical-align: top; }
        .qty { width: 60pt; text-align: right; }
        th.qty { text-align: right; }
        .subtitle { display: block; font-size: 9pt; color: #5a5048; }
        .contents { margin: 4pt 0 0; padding: 0 0 0 14pt; font-size: 9pt; color: #5a5048; }
        .contents li { margin: 0; padding: 1pt 0; }
        .gift { border: 0.75pt solid #c4a35a; padding: 12pt 14pt; page-break-inside: avoid; }
        .gift p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
        @media print {
            body { padding: 0; }
            .toolbar { display: none; }
        }
    </style>
</head>
<body>
<div class="sheet">
    <div class="toolbar">
        <button type="button" id="print-slip">{{ __('Print') }}</button>
    </div>

    <div class="masthead">
        <p class="eyebrow">Maison Anversa</p>
        <h1>{{ __('Packing slip') }}</h1>
        <p class="meta">{{ $reference }} · {{ $date }}</p>
    </div>

    <div class="block">
        <h2>{{ __('Ship to') }}</h2>
        <p style="margin:0">
            {{ $name }}<br>
            {{ $shipping['line1'] }}@if (filled($shipping['line2'])), {{ $shipping['line2'] }}@endif<br>
            {{ $shipping['postal_code'] }} {{ $shipping['city'] }}<br>
            {{ $shipping['country'] }}
            @if (filled($phone))
                <br>{{ $phone }}
            @endif
        </p>
    </div>

    <div class="block">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Product') }}</th>
                    <th class="qty">{{ __('Quantity') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>
                        {{ $line['name'] }}
                        @if ($line['edition_number'] !== null)
                            · Nº {{ $line['edition_number'] }}
                        @endif
                        @if (! empty($line['sku']))
                            <span class="subtitle">{{ __('SKU') }}: {{ $line['sku'] }}</span>
                        @endif
                        @if ($line['subtitle'] !== '')
                            <span class="subtitle">{{ $line['subtitle'] }}</span>
                        @endif
                        @if (! empty($line['bundle_contents']))
                            <span class="subtitle">{{ __('This set includes') }}</span>
                            <ul class="contents">
                                @foreach ($line['bundle_contents'] as $child)
                                    <li>
                                        {{ $child['name'] }} × {{ $child['quantity'] }}
                                        @if (! empty($child['sku']))
                                            · {{ __('SKU') }}: {{ $child['sku'] }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </td>
                    <td class="qty">{{ $line['quantity'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if ($isGift)
        <div class="gift">
            <h2>{{ __('This is a gift') }}</h2>
            <p>{{ $giftMessage ?? __('No message was written.') }}</p>
        </div>
    @endif
</div>
<script nonce="{{ Vite::cspNonce() }}">
    document.getElementById('print-slip').addEventListener('click', function () { window.print(); });
</script>
</body>
</html>
