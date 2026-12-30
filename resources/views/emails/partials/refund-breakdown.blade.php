{{-- What was paid, what was kept and why, and what went back. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px;border-collapse:collapse;">
    @if ($refund['paid'] !== null)
        <tr>
            <td align="left" style="padding:6px 0;border-bottom:1px solid #E8DFD4;text-align:left;">{{ __('Paid amount') }}</td>
            <td align="right" style="padding:6px 0 6px 16px;border-bottom:1px solid #E8DFD4;white-space:nowrap;vertical-align:top;">{{ $refund['paid'] }}</td>
        </tr>
    @endif
    @if ($refund['deduction'] !== null)
        <tr>
            <td align="left" style="padding:6px 0;border-bottom:1px solid #E8DFD4;text-align:left;">{{ __('Deduction') }}@if (filled($refund['reason'])) ({{ $refund['reason'] }})@endif</td>
            <td align="right" style="padding:6px 0 6px 16px;border-bottom:1px solid #E8DFD4;white-space:nowrap;vertical-align:top;">− {{ $refund['deduction'] }}</td>
        </tr>
    @endif
    <tr>
        <td align="left" style="padding:8px 0;text-align:left;"><strong style="color:#291C18;">{{ __('Refunded') }}</strong></td>
        <td align="right" style="padding:8px 0 8px 16px;white-space:nowrap;"><strong style="color:#291C18;">{{ $refund['refunded'] }}</strong></td>
    </tr>
</table>
