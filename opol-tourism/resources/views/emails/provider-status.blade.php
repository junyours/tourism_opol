<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Account Status - Opol Tourism</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 0;
        }
        .wrapper {
            max-width: 600px;
            margin: 40px auto;
            background-color: #ffffff;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .header {
            background-color: {{ $status === 'approved' ? '#16a34a' : '#dc2626' }};
            padding: 32px 24px;
            text-align: center;
        }
        .header h1 {
            color: #ffffff;
            margin: 0;
            font-size: 22px;
        }
        .header p {
            color: #ffffff;
            margin: 8px 0 0;
            font-size: 14px;
            opacity: 0.85;
        }
        .body {
            padding: 32px 24px;
        }
        .body p {
            color: #374151;
            font-size: 15px;
            line-height: 1.7;
            margin: 0 0 16px;
        }
        .reason-box {
            background-color: #fef2f2;
            border-left: 4px solid #dc2626;
            border-radius: 6px;
            padding: 16px 20px;
            margin: 20px 0;
        }
        .reason-box p {
            color: #991b1b;
            margin: 0;
            font-size: 14px;
        }
        .reason-box strong {
            display: block;
            margin-bottom: 6px;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .approved-box {
            background-color: #f0fdf4;
            border-left: 4px solid #16a34a;
            border-radius: 6px;
            padding: 16px 20px;
            margin: 20px 0;
        }
        .approved-box p {
            color: #166534;
            margin: 0;
            font-size: 14px;
        }
        .btn {
            display: inline-block;
            margin-top: 8px;
            padding: 12px 28px;
            background-color: {{ $status === 'approved' ? '#16a34a' : '#dc2626' }};
            color: #ffffff;
            text-decoration: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: bold;
        }
        .footer {
            background-color: #f9fafb;
            padding: 20px 24px;
            text-align: center;
            border-top: 1px solid #e5e7eb;
        }
        .footer p {
            color: #9ca3af;
            font-size: 12px;
            margin: 0;
        }
    </style>
</head>
<body>
    <div class="wrapper">

        {{-- Header --}}
        <div class="header">
            @if($status === 'approved')
                <h1>🎉 You're Approved!</h1>
                <p>Welcome to Opol Tourism as a Local Provider</p>
            @else
                <h1>Account Registration Rejected</h1>
                <p>Your Local Provider application was not approved</p>
            @endif
        </div>

        {{-- Body --}}
        <div class="body">
            <p>Hi <strong>{{ $fullName }}</strong>,</p>

            @if($status === 'approved')
                <p>
                    Great news! Your Local Provider account has been <strong>approved</strong> by the Barangay Staff.
                    You can now log in to the Opol Tourism mobile app and start managing your listings.
                </p>
                <div class="approved-box">
                    <p>✅ Your account is now active. Open the Opol Tourism app and log in to get started.</p>
                </div>
                <p>
                    If you have any questions or need assistance, feel free to reach out to the Barangay Staff.
                </p>

            @else
                <p>
                    We're sorry to inform you that your Local Provider account registration has been
                    <strong>rejected</strong> by the Barangay Staff.
                </p>

                @if($reason)
                    <div class="reason-box">
                        <strong>Reason for Rejection:</strong>
                        <p>{{ $reason }}</p>
                    </div>
                @endif

                <p>
                    You may update your information and documents, then resubmit your application
                    through the Opol Tourism mobile app.
                </p>
                <p>
                    If you believe this is a mistake, please contact the Barangay Staff directly.
                </p>
            @endif
        </div>

        {{-- Footer --}}
        <div class="footer">
            <p>Opol Tourism Office &mdash; Opol, Misamis Oriental</p>
            <p style="margin-top: 4px;">This is an automated message, please do not reply.</p>
        </div>

    </div>
</body>
</html>