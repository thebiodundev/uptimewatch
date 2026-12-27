<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $alertSubject }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background-color:#ffffff;border:1px solid #e4e4e7;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="padding:20px 24px;background-color:#18181b;color:#ffffff;">
                            <div style="font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#a1a1aa;">UptimeWatch Account Security</div>
                            <h1 style="margin:6px 0 0;font-size:18px;font-weight:700;line-height:1.3;">{{ $alertTitle }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px;">
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#3f3f46;">
                                {{ $alertSummary }}
                            </p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#fafafa;border:1px solid #e4e4e7;border-radius:8px;margin-bottom:20px;">
                                <tr>
                                    <td style="padding:12px 16px;font-size:13px;color:#52525b;">
                                        <strong>Time (UTC):</strong> {{ $occurredAt }}
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 20px;font-size:13px;line-height:1.5;color:#71717a;">
                                If you did not perform this action, sign in immediately, change your administrator password, and revoke active sessions.
                            </p>
                            <a href="{{ $dashboardUrl }}" style="display:inline-block;padding:10px 18px;background-color:#059669;color:#ffffff;text-decoration:none;border-radius:8px;font-size:13px;font-weight:600;">
                                Review Account Security
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;border-top:1px solid #e4e4e7;font-size:12px;color:#71717a;">
                            UptimeWatch — Self-hosted monitoring &amp; security notifications. Never share your password, MFA codes, or recovery codes.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
