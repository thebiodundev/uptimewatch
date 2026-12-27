<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>UptimeWatch Recovery: {{ $monitorName }} is UP</title>
  </head>
  <body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f8fafc;padding:24px 12px;">
      <tr>
        <td align="center">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
            <tr>
              <td style="padding:24px 28px;border-bottom:1px solid #e2e8f0;background-color:#ffffff;">
                <span style="display:inline-block;font-size:16px;font-weight:700;color:#0f172a;letter-spacing:-0.01em;">UptimeWatch</span>
                <span style="float:right;display:inline-block;padding:4px 10px;border-radius:999px;background-color:#ecfdf5;border:1px solid #a7f3d0;color:#059669;font-size:12px;font-weight:600;">RECOVERED</span>
              </td>
            </tr>
            <tr>
              <td style="padding:28px;">
                <h1 style="margin:0 0 8px 0;font-size:22px;line-height:1.3;color:#0f172a;">{{ $monitorName }} is back up</h1>
                <p style="margin:0 0 24px 0;font-size:14px;line-height:1.6;color:#475569;">
                  Your website is responding normally again. Incident #{{ $incidentId }} has been marked resolved.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e2e8f0;border-radius:12px;background-color:#f8fafc;margin-bottom:24px;">
                  <tr>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;width:36%;">Website</td>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:14px;font-weight:600;color:#0f172a;">{{ $monitorName }}</td>
                  </tr>
                  <tr>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">URL</td>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#0f172a;word-break:break-all;">{{ $monitorUrl }}</td>
                  </tr>
                  <tr>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">Recovery Status</td>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:700;color:#059669;">UP (Operational)</td>
                  </tr>
                  <tr>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">Incident Reference</td>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;color:#0f172a;">Incident #{{ $incidentId }}</td>
                  </tr>
                  <tr>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:12px;color:#64748b;">Outage Duration</td>
                    <td style="padding:12px 16px;border-bottom:1px solid #e2e8f0;font-size:13px;font-weight:600;color:#0f172a;">{{ $outageDuration }}</td>
                  </tr>
                  <tr>
                    <td style="padding:12px 16px;font-size:12px;color:#64748b;">Recovered At</td>
                    <td style="padding:12px 16px;font-size:13px;color:#0f172a;">{{ $recoveredAt }}</td>
                  </tr>
                </table>

                <a href="{{ $dashboardUrl }}" style="display:inline-block;padding:12px 20px;border-radius:10px;background-color:#059669;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;">
                  View Resolved Incident
                </a>
              </td>
            </tr>
            <tr>
              <td style="padding:16px 28px;border-top:1px solid #e2e8f0;background-color:#f8fafc;font-size:12px;color:#64748b;">
                UptimeWatch — Know when your website goes down. Self-hosted monitoring alert.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
