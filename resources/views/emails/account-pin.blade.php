<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('store.name') }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F1EA;font-family:Arial,Helvetica,sans-serif;color:#2B2622;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F1EA;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="560" cellpadding="0" cellspacing="0"
                   style="max-width:560px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #E7E2D8;">

                <!-- Header -->
                <tr>
                    <td style="background:#1F1B18;padding:22px 28px;">
                        <div style="font-family:Georgia,'Times New Roman',serif;font-size:22px;color:#ffffff;letter-spacing:.5px;">
                            {{ config('store.name') }}
                        </div>
                        <div style="font-size:12px;color:#B8AFA3;margin-top:2px;">InvenPOS &middot; Inventory &amp; Point of Sale</div>
                    </td>
                </tr>
                <tr><td style="background:#B5483F;height:4px;font-size:0;line-height:0;">&nbsp;</td></tr>

                <!-- Body -->
                <tr>
                    <td style="padding:30px 28px 8px 28px;">
                        <div style="font-family:Georgia,'Times New Roman',serif;font-size:24px;color:#1F1B18;">
                            @if ($isReset)
                                Your PIN was reset
                            @else
                                Welcome, {{ $name }}
                            @endif
                        </div>
                        <p style="font-size:15px;line-height:1.6;color:#4A433C;margin:12px 0 0 0;">
                            @if ($isReset)
                                An administrator generated a new PIN for your account. Use it to sign in below.
                            @else
                                An administrator created your {{ strtolower($roleLabel) }} account. Use the details below to sign in for the first time.
                            @endif
                        </p>
                    </td>
                </tr>

                <!-- Account details -->
                <tr>
                    <td style="padding:18px 28px 0 28px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
                               style="background:#F8F6F1;border-radius:8px;border:1px solid #E7E2D8;">
                            <tr>
                                <td style="padding:12px 16px;font-size:13px;color:#7A7167;width:110px;">Username</td>
                                <td style="padding:12px 16px;font-size:15px;font-weight:bold;">{{ $username }}</td>
                            </tr>
                            <tr>
                                <td style="padding:0 16px 12px 16px;font-size:13px;color:#7A7167;">Role</td>
                                <td style="padding:0 16px 12px 16px;font-size:15px;font-weight:bold;">{{ $roleLabel }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <!-- PIN -->
                <tr>
                    <td align="center" style="padding:24px 28px 4px 28px;">
                        <div style="font-size:12px;letter-spacing:1.5px;color:#7A7167;text-transform:uppercase;">Your 6-digit PIN</div>
                        <div style="margin-top:8px;display:inline-block;background:#FBEFEC;border:1px dashed #B5483F;border-radius:8px;
                                    padding:14px 28px;font-family:'Courier New',monospace;font-size:34px;letter-spacing:10px;
                                    font-weight:bold;color:#B5483F;">
                            {{ $pin }}
                        </div>
                    </td>
                </tr>

                <!-- Button -->
                <tr>
                    <td align="center" style="padding:24px 28px 8px 28px;">
                        <a href="{{ url('/login') }}"
                           style="background:#B5483F;color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px;
                                  padding:13px 34px;border-radius:6px;display:inline-block;">
                            Open InvenPOS
                        </a>
                    </td>
                </tr>

                <!-- Steps -->
                <tr>
                    <td style="padding:18px 28px 6px 28px;">
                        <div style="font-size:14px;font-weight:bold;color:#1F1B18;margin-bottom:6px;">What happens next</div>
                        <ol style="margin:0;padding-left:20px;font-size:14px;line-height:1.7;color:#4A433C;">
                            <li>Sign in with your username and the PIN above.</li>
                            <li>You will be asked to create your own password right away.</li>
                            <li>After that, the PIN stops working and the system opens.</li>
                        </ol>
                    </td>
                </tr>

                <!-- Warning -->
                <tr>
                    <td style="padding:16px 28px 28px 28px;">
                        <div style="font-size:13px;line-height:1.6;color:#7A5A1E;background:#FFF6DF;border-radius:6px;padding:10px 14px;">
                            Keep this email private and do not share your PIN. If you did not expect this message,
                            please tell your administrator.
                        </div>
                    </td>
                </tr>

                <!-- Footer -->
                <tr>
                    <td style="background:#F8F6F1;padding:16px 28px;font-size:12px;color:#9A9087;text-align:center;border-top:1px solid #E7E2D8;">
                        {{ config('store.name') }} &middot; {{ config('store.address') }}<br>
                        This is an automated message. Please do not reply.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>