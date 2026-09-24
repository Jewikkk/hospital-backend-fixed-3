<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Here&#039;s your verification code</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f6f8;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="padding:28px 32px 0 32px;">
                            <p style="margin:0;font-size:15px;line-height:1.6;">Hello {{ $userName }},</p>
                            <p style="margin:12px 0 0 0;font-size:15px;line-height:1.6;">
                                Here&#039;s your verification code for {{ $hospitalName }}
                                (<a href="{{ $appUrl }}" style="color:#1a56db;text-decoration:underline;">{{ $appUrl }}</a>).
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:20px 32px 0 32px;">
                            <p style="margin:0;font-size:32px;font-weight:700;letter-spacing:10px;">{{ trim(chunk_split($code, 1, ' ')) }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 32px 0 32px;">
                            <p style="margin:0;font-size:14px;line-height:1.6;">The code can only be used once and is valid for {{ $ttlMinutes }} minutes.</p>
                            <p style="margin:8px 0 0 0;font-size:14px;line-height:1.6;">Never share this code with anyone &mdash; hospital staff will never ask for it.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 32px 0 32px;">
                            <p style="margin:0;font-size:14px;line-height:1.6;">If this wasn&#039;t you, please secure your account immediately and contact your System Administrator.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px 0 32px;">
                            <p style="margin:0;font-size:13px;font-weight:700;">Login request details:</p>
                            <p style="margin:6px 0 0 0;font-size:13px;line-height:1.6;">This login request was made from &#039;{{ $ip }}&#039;</p>
                            <p style="margin:12px 0 0 0;font-size:13px;font-weight:700;">Browser identity for this request:</p>
                            <p style="margin:6px 0 0 0;font-size:13px;line-height:1.6;word-break:break-word;">{{ $userAgent }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px 32px 28px 32px;border-top:1px solid #f1f5f9;margin-top:24px;">
                            <p style="margin:0;font-size:12px;color:#6b7280;">{{ $hospitalName }} &middot; Automated security message, please do not reply.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
