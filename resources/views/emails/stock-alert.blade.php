@php $isOut = $kind === 'out'; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $isOut ? 'Out of stock' : 'Low stock' }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f1ec;font-family:Arial,Helvetica,sans-serif;color:#2b2b2b;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f1ec;padding:24px 12px;">
<tr><td align="center">

    <table role="presentation" width="520" cellpadding="0" cellspacing="0" style="max-width:520px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;">

        {{-- Header --}}
        <tr><td style="background:{{ $isOut ? '#c62828' : '#b26a00' }};padding:22px 28px;">
            <div style="color:#ffffffcc;font-size:12px;letter-spacing:1.5px;text-transform:uppercase;">{{ config('app.name', 'InvenPOS') }}</div>
            <div style="color:#ffffff;font-size:24px;font-weight:bold;margin-top:6px;">
                {{ $isOut ? 'Out of stock' : 'Running low' }}
            </div>
            <div style="color:#ffffffcc;font-size:13px;margin-top:6px;">{{ now('Asia/Manila')->format('l, F j, Y · g:i A') }}</div>
        </td></tr>

        {{-- Product --}}
        <tr><td style="padding:24px 28px 8px 28px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                <td width="96" valign="top">
                    @if ($item['file'])
                        <img src="{{ $message->embed($item['file']) }}" width="84" height="84" alt="" style="display:block;width:84px;height:84px;object-fit:cover;border-radius:10px;">
                    @elseif ($item['url'])
                        <img src="{{ $item['url'] }}" width="84" height="84" alt="" style="display:block;width:84px;height:84px;object-fit:cover;border-radius:10px;">
                    @else
                        <div style="width:84px;height:84px;line-height:84px;text-align:center;background:#e7e2d8;color:#8a8173;font-size:30px;font-weight:bold;border-radius:10px;">{{ strtoupper(mb_substr($item['name'], 0, 1)) }}</div>
                    @endif
                </td>
                <td valign="top">
                    <div style="font-size:19px;font-weight:bold;color:#212529;">{{ $item['name'] }}</div>
                    <div style="font-size:12px;color:#8a8f94;margin-top:4px;">
                        {{ $item['sku'] }}@if ($item['category']) &nbsp;·&nbsp; {{ $item['category'] }}@endif
                    </div>
                    <div style="margin-top:12px;">
                        <span style="display:inline-block;padding:6px 14px;border-radius:16px;font-size:13px;font-weight:bold;
                                     background:{{ $isOut ? '#fdecea' : '#fff4e0' }};color:{{ $isOut ? '#c62828' : '#b26a00' }};">
                            {{ $isOut ? 'Out of stock' : $item['qty'] . ' left' }}
                        </span>
                    </div>
                </td>
            </tr></table>
        </td></tr>

        {{-- What it means --}}
        <tr><td style="padding:8px 28px 4px 28px;">
            <p style="font-size:14px;line-height:1.55;color:#555;margin:0;">
                @if ($isOut)
                    This product has just run out. It cannot be sold until it is restocked.
                @else
                    This product has just reached its reorder level of <strong>{{ $item['reorder'] }}</strong>. Time to plan a restock.
                @endif
            </p>
            <p style="font-size:12px;color:#8a8f94;margin:10px 0 0 0;">
                You get one alert when stock first crosses the line, not one for every sale.
            </p>
        </td></tr>

        {{-- Button --}}
        <tr><td align="center" style="padding:20px 28px 26px 28px;">
            <a href="{{ route('low-stock.index') }}" style="display:inline-block;background:#212529;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:13px 28px;border-radius:8px;">
                Open the Low stock page
            </a>
            <div style="font-size:11px;color:#a09a8d;margin-top:10px;">The button works on the store network.</div>
        </td></tr>

        {{-- Footer --}}
        <tr><td style="background:#f8f6f1;padding:14px 28px;font-size:12px;color:#8a8f94;text-align:center;">
            Sent automatically by {{ config('app.name', 'InvenPOS') }}. A summary of everything low also arrives every morning.
        </td></tr>
    </table>

</td></tr>
</table>
</body>
</html>