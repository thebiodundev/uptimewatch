<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>UptimeWatch Test Notification</title>
  </head>
  <body style="margin:0;padding:0;background-color:#f8fafc;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f8fafc;padding:24px 12px;">
      <tr>
        <td align="center">
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
            <tr>
              <td style="padding:24px 28px;border-bottom:1px solid #e2e8f0;background-color:#ffffff;">
                <span style="display:inline-block;font-size:16px;font-weight:700;color:#0f172a;">UptimeWatch</span>
                <span style="float:right;display:inline-block;padding:4px 10px;border-radius:999px;background-color:#ecfdf5;border:1px solid #a7f3d0;color:#059669;font-size:12px;font-weight:600;">TEST</span>
              </td>
            </tr>
            <tr>
              <td style="padding:28px;">
                <h1 style="margin:0 0 8px 0;font-size:20px;color:#0f172a;">Test email notification</h1>
                <p style="margin:0 0 20px 0;font-size:14px;line-height:1.6;color:#475569;">
                  Your UptimeWatch email delivery pipeline is working. Downtime and recovery alerts will be delivered to this address when enabled.
                </p>
                <p style="margin:0 0 24px 0;font-size:13px;color:#64748b;">
                  Sent at: <strong style="color:#0f172a;">{{ $sentAt }}</strong>
                </p>
                <a href="{{ $dashboardUrl }}" style="display:inline-block;padding:11px 18px;border-radius:10px;background-color:#059669;color:#ffffff;text-decoration:none;font-size:14px;font-weight:600;">
                  Open UptimeWatch
                </a>
              </td>
            </tr>
            <tr>
              <td style="padding:16px 28px;border-top:1px solid #e2e8f0;background-color:#f8fafc;font-size:12px;color:#64748b;">
                UptimeWatch — Know when your website goes down.
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
