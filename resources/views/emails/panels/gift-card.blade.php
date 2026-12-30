{{-- The gift card itself, above the editable text of the "Gift card" email. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;background:#012169;border-radius:16px;color:#ffffff;">
    <tr>
        <td style="padding:22px 22px 6px;font-size:12px;letter-spacing:2px;color:#ffc631;font-weight:bold;">GIFT CARD</td>
        <td align="right" style="padding:22px 22px 6px;font-size:26px;font-weight:bold;">{{ $data['amount'] ?? '' }}</td>
    </tr>
    <tr>
        <td colspan="2" style="padding:18px 22px 6px;font-size:11px;letter-spacing:2px;color:#b9c4dd;">CODE</td>
    </tr>
    <tr>
        <td colspan="2" style="padding:0 22px 22px;font-family:'Courier New',monospace;font-size:22px;font-weight:bold;letter-spacing:2px;">{{ $data['code'] ?? '' }}</td>
    </tr>
</table>
