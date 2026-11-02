<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Low stock alert</title>
</head>
<body style="margin:0;padding:0;background:#f3f1ec;font-family:Arial,Helvetica,sans-serif;color:#2b2b2b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f1ec;padding:24px 12px;">
<tr><td align="center">

    <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;">

        {{-- Header --}}
        <tr><td style="background:#212529;padding:24px 28px;">
            <div style="color:#b9b2a5;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;">{{ config('app.name', 'InvenPOS') }}</div>
            <div style="color:#ffffff;font-size:24px;font-weight:bold;margin-top:6px;">Low stock alert</div>
            <div style="color:#b9b2a5;font-size:13px;margin-top:6px;">{{ now('Asia/Manila')->format('l, F j, Y') }}</div>
        </td></tr>

        {{-- Summary --}}
        <tr><td style="padding:20px 28px 8px 28px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td width="50%" style="padding-right:6px;">
                    <div style="background:#fdecea;border-radius:8px;padding:14px 16px;">
                        <div style="font-size:28px;font-weight:bold;color:#c62828;">{{ $outCount }}</div>
                        <div style="font-size:12px;color:#8a3b36;text-transform:uppercase;letter-spacing:.8px;">Out of stock</div>
                    </div>
                </td>
                <td width="50%" style="padding-left:6px;">
                    <div style="background:#fff4e0;border-radius:8px;padding:14px 16px;">
                        <div style="font-size:28px;font-weight:bold;color:#b26a00;">{{ $lowCount }}</div>
                        <div style="font-size:12px;color:#7d5a1f;text-transform:uppercase;letter-spacing:.8px;">Running low</div>
                    </div>
                </td>
            </tr></table>
            <p style="font-size:14px;line-height:1.5;color:#555;margin:16px 0 4px 0;">
                These products are at or below their reorder level. The most urgent are listed first.
            </p>
        </td></tr>

        {{-- Items --}}
        <tr><td style="padding:8px 28px 8px 28px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                @foreach ($items as $it)
                    @php $isOut = $it['qty'] <= 0; @endphp
                    <tr>
                        <td style="padding:12px 0;border-top:1px solid #eeebe4;" width="72" valign="middle">
                            @if ($it['file'])
                                <img src="{{ $message->embed($it['file']) }}" width="60" height="60" alt="" style="display:block;width:60px;height:60px;object-fit:cover;border-radius:8px;">
                            @elseif ($it['url'])
                                <img src="{{ $it['url'] }}" width="60" height="60" alt="" style="display:block;width:60px;height:60px;object-fit:cover;border-radius:8px;">
                            @else
                                <div style="width:60px;height:60px;line-height:60px;text-align:center;background:#e7e2d8;color:#8a8173;font-size:22px;font-weight:bold;border-radius:8px;">{{ strtoupper(mb_substr($it['name'], 0, 1)) }}</div>
                            @endif
                        </td>
                        <td style="padding:12px 10px;border-top:1px solid #eeebe4;" valign="middle">
                            <div style="font-size:15px;font-weight:bold;color:#212529;">{{ $it['name'] }}</div>
                            <div style="font-size:12px;color:#8a8f94;margin-top:3px;">
                                {{ $it['sku'] }}@if ($it['category']) &nbsp;·&nbsp; {{ $it['category'] }}@endif
                            </div>
                        </td>
                        <td style="padding:12px 0;border-top:1px solid #eeebe4;" align="right" valign="middle" width="110">
                            <span style="display:inline-block;padding:5px 12px;border-radius:14px;font-size:12px;font-weight:bold;
                                         background:{{ $isOut ? '#fdecea' : '#fff4e0' }};color:{{ $isOut ? '#c62828' : '#b26a00' }};">
                                {{ $isOut ? 'Out of stock' : $it['qty'] . ' left' }}
                            </span>
                            <div style="font-size:11px;color:#8a8f94;margin-top:5px;">Reorder at {{ $it['reorder'] }}</div>
                        </td>
                    </tr>
                @endforeach
            </table>

            @if ($more > 0)
                <p style="font-size:13px;color:#8a8f94;margin:12px 0 0 0;">and {{ $more }} more. Open the Low stock page to see the full list.</p>
            @endif
        </td></tr>

        {{-- Button --}}
        <tr><td align="center" style="padding:20px 28px 28px 28px;">
            <a href="{{ route('low-stock.index') }}" style="display:inline-block;background:#212529;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:13px 28px;border-radius:8px;">
                Open the Low stock page
            </a>
            <div style="font-size:11px;color:#a09a8d;margin-top:10px;">The button works on the store network.</div>
        </td></tr>

        {{-- Footer --}}
        <tr><td style="background:#f8f6f1;padding:16px 28px;font-size:12px;color:#8a8f94;text-align:center;">
            Sent automatically by {{ config('app.name', 'InvenPOS') }} every morning when stock is low.
        </td></tr>
    </table>

</td></tr>
</table>
</body>
</html>