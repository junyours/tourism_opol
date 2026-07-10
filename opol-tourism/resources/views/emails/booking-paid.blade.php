<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Booking</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f7; padding: 24px; }
        .wrapper { max-width: 560px; margin: 0 auto; }
        .card { background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 2px 16px rgba(0,0,0,0.08); }
        .header { background: linear-gradient(135deg, #7f1d1d, #b91c1c); padding: 32px 28px; text-align: center; }
        .header-icon { font-size: 48px; margin-bottom: 12px; }
        .header-title { color: #ffffff; font-size: 22px; font-weight: 800; margin-bottom: 4px; }
        .header-sub { color: rgba(255,255,255,0.7); font-size: 14px; }
        .body { padding: 28px; }
        .greeting { font-size: 16px; color: #2d1f1c; margin-bottom: 16px; }
        .greeting strong { color: #b91c1c; }
        .detail-card { background: #fef2f2; border-radius: 12px; padding: 20px; margin-bottom: 20px; border: 1px solid #fecaca; }
        .detail-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid rgba(185,28,28,0.1); }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { font-size: 12px; font-weight: 700; color: #9b7b6e; text-transform: uppercase; letter-spacing: 0.5px; }
        .detail-value { font-size: 14px; font-weight: 600; color: #2d1f1c; text-align: right; max-width: 60%; }
        .price { color: #b91c1c; font-size: 18px; font-weight: 900; }
        .note { background: #fff8f7; border-left: 3px solid #b91c1c; padding: 12px 16px; border-radius: 0 8px 8px 0; margin-bottom: 20px; font-size: 13px; color: #5c4038; line-height: 1.6; }
        .cta { text-align: center; margin-bottom: 24px; }
        .cta-text { font-size: 14px; color: #9b7b6e; line-height: 1.6; }
        .footer { background: #fef2f2; padding: 20px 28px; text-align: center; }
        .footer-logo { font-size: 16px; font-weight: 800; color: #b91c1c; margin-bottom: 4px; }
        .footer-text { font-size: 12px; color: #9b7b6e; }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="card">
            <div class="header">
                <div class="header-icon">🗓️</div>
                <div class="header-title">New Booking Received!</div>
                <div class="header-sub">A tourist has booked and paid for your tour</div>
            </div>

            <div class="body">
                <p class="greeting">Hi <strong>{{ $guideName }}</strong>,</p>
                <p style="font-size:14px;color:#5c4038;margin-bottom:20px;line-height:1.6;">
                    Great news! <strong>{{ $touristName }}</strong> has booked and paid for your tour.
                    Here are the booking details:
                </p>

                <div class="detail-card">
                    <div class="detail-row">
                        <span class="detail-label">Package</span>
                        <span class="detail-value">{{ $packageName }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Tourist</span>
                        <span class="detail-value">{{ $touristName }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Date</span>
                        <span class="detail-value">{{ \Carbon\Carbon::parse($bookingDate)->format('F d, Y') }}</span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Group Size</span>
                        <span class="detail-value">{{ $groupSize }} {{ $groupSize === 1 ? 'person' : 'people' }}</span>
                    </div>
                    @if($meetingPoint)
                    <div class="detail-row">
                        <span class="detail-label">Meeting Point</span>
                        <span class="detail-value">{{ $meetingPoint }}</span>
                    </div>
                    @endif
                    <div class="detail-row">
                        <span class="detail-label">Total Paid</span>
                        <span class="detail-value price">₱{{ number_format($totalPrice, 2) }}</span>
                    </div>
                </div>

                @if($notes)
                <div class="note">
                    <strong>📝 Tourist's Notes:</strong><br>{{ $notes }}
                </div>
                @endif

                <div class="cta">
                    <p class="cta-text">
                        Please check your app for full booking details.<br>
                        If you are unable to accommodate this booking, you may decline it through the app.
                    </p>
                </div>
            </div>

            <div class="footer">
                <div class="footer-logo">🏖️ Wonderful Opol</div>
                <div class="footer-text">Opol Tourism Office · Opol, Misamis Oriental</div>
                <div class="footer-text" style="margin-top:4px;">This is an automated notification. Please do not reply to this email.</div>
            </div>
        </div>
    </div>
</body>
</html>