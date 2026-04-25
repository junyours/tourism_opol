<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f5f5f5; margin: 0; padding: 20px; }
        .card { background: white; border-radius: 16px; max-width: 480px; margin: 0 auto; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.08); }
        .top-strip { height: 5px; background: linear-gradient(90deg, #0e9f6e, #0b7a55); }
        .body { padding: 36px 32px; }
        .logo { text-align: center; margin-bottom: 24px; }
        .logo h1 { font-size: 22px; font-weight: 800; color: #0f2318; margin: 0; }
        .logo p { font-size: 11px; color: #6b8c78; letter-spacing: 1px; text-transform: uppercase; margin: 4px 0 0; }
        .greeting { font-size: 15px; color: #2d5040; margin-bottom: 8px; }
        .message { font-size: 13px; color: #6b8c78; line-height: 1.6; margin-bottom: 28px; }
        .otp-wrap { text-align: center; margin-bottom: 28px; }
        .otp-label { font-size: 11px; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; color: #6b8c78; margin-bottom: 12px; }
        .otp-code { display: inline-block; font-size: 42px; font-weight: 800; letter-spacing: 12px; color: #0e9f6e; background: rgba(14,159,110,0.08); padding: 16px 28px; border-radius: 14px; border: 2px dashed rgba(14,159,110,0.3); }
        .expire { text-align: center; font-size: 12px; color: #9b7b6e; margin-bottom: 24px; }
        .expire strong { color: #e85d4f; }
        .warning { background: #fff8f0; border-left: 3px solid #e85d4f; padding: 12px 16px; border-radius: 8px; font-size: 12px; color: #9b7b6e; line-height: 1.5; }
        .footer { text-align: center; padding: 20px 32px; background: #f9f9f9; font-size: 11px; color: #b0b0b0; }
    </style>
</head>
<body>
    <div class="card">
        <div class="top-strip"></div>
        <div class="body">
            <div class="logo">
                <h1>Opol Tourism</h1>
                <p>Monitoring System</p>
            </div>
            <p class="greeting">Hello, {{ $name }}!</p>
            <p class="message">
                We received a request to reset your password. Use the OTP code below to proceed.
                This code is valid for <strong>10 minutes</strong>.
            </p>
            <div class="otp-wrap">
                <div class="otp-label">Your OTP Code</div>
                <div class="otp-code">{{ $otp }}</div>
            </div>
            <p class="expire">This code expires in <strong>10 minutes</strong>.</p>
            <div class="warning">
                ⚠️ If you did not request a password reset, please ignore this email.
                Your account is safe and no changes have been made.
            </div>
        </div>
        <div class="footer">
            © {{ date('Y') }} Opol Tourism Monitoring System · Do not reply to this email
        </div>
    </div>
</body>
</html>