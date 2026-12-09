<!doctype html>
<html lang="en">
<body style="margin:0;background:#f4f5f7;color:#202124;font-family:Arial,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #e5e7eb;">
                    <tr>
                        <td style="padding:32px;">
                            <h1 style="margin:0 0 16px;font-size:24px;">Your temporary LEMU password</h1>
                            <p style="margin:0 0 16px;">Hello {{ $studentName }},</p>
                            <p style="margin:0 0 16px;">A faculty member or administrator requested a password reset for your account.</p>
                            <p style="margin:0 0 8px;font-weight:bold;">Temporary password</p>
                            <p style="margin:0 0 20px;padding:14px;background:#f4f5f7;font-family:monospace;font-size:18px;letter-spacing:1px;">{{ $temporaryPassword }}</p>
                            <p style="margin:0 0 20px;">Email apps cannot copy directly to your clipboard. Open the secure page below to use its copy button.</p>
                            <p style="margin:0 0 24px;">
                                <a href="{{ $copyPasswordUrl }}" style="display:inline-block;padding:12px 18px;background:#6b1730;color:#ffffff;text-decoration:none;font-weight:bold;">
                                    &#128203; Copy temporary password
                                </a>
                            </p>
                            <p style="margin:0 0 20px;">This secure copy link expires in 24 hours. After signing in, you must choose a new password before continuing.</p>
                            <p style="margin:0 0 20px;"><a href="{{ $loginUrl }}">Sign in to LEMU</a></p>
                            <p style="margin:0;color:#62676f;font-size:13px;">If you did not request this, contact your faculty or college administrator.</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
