<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{{ $alertSubject }}</title>
</head>
<body style="margin:0;padding:24px;background-color:#0f172a;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
    <tr>
      <td style="padding:20px 24px;background:{{ $isRecovery ? '#065f46' : '#92400e' }};color:#ffffff;">
        <div style="font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;opacity:0.9;">UptimeWatch Advanced Monitoring</div>
        <h1 style="margin:6px 0 0;font-size:20px;line-height:1.3;">{{ $alertTitle }}</h1>
      </td>
    </tr>
    <tr>
      <td style="padding:24px;">
        <p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#334155;">{{ $alertSummary }}</p>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:20px;">
          <tr>
            <td style="padding:12px 16px;font-size:13px;color:#64748b;">Status</td>
            <td style="padding:12px 16px;font-size:13px;font-weight:600;color:{{ $isRecovery ? '#047857' : '#b45309' }};text-align:right;">
              {{ $isRecovery ? 'Recovered' : 'Attention Required' }}
            </td>
          </tr>
          <tr>
            <td style="padding:12px 16px;font-size:13px;color:#64748b;border-top:1px solid #e2e8f0;">Timestamp</td>
            <td style="padding:12px 16px;font-size:13px;color:#0f172a;text-align:right;border-top:1px solid #e2e8f0;">{{ $occurredAt }}</td>
          </tr>
        </table>
        <a href="{{ $dashboardUrl }}" style="display:inline-block;padding:10px 18px;background:#0f172a;color:#ffffff;text-decoration:none;border-radius:8px;font-size:14px;font-weight:600;">
          Open Advanced Monitoring
        </a>
      </td>
    </tr>
    <tr>
      <td style="padding:16px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
        Sent by your self-hosted UptimeWatch instance.
      </td>
    </tr>
  </table>
</body>
</html>
