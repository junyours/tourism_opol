<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Reset Successful — Opol Tourism</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --coral: #e85d4f;
            --coral-dark: #c73e2f;
            --teal: #2d6a4f;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            background: 
                radial-gradient(ellipse 80% 60% at 10% 15%, rgba(232,93,79,.15) 0%, transparent 55%),
                radial-gradient(ellipse 70% 70% at 88% 85%, rgba(45,106,79,.12) 0%, transparent 55%),
                radial-gradient(ellipse 55% 55% at 50% 50%, rgba(232,93,79,.08) 0%, transparent 70%),
                linear-gradient(145deg, #fdf5ef 0%, #f8ebe2 45%, #fdf5ef 100%);
            background-attachment: fixed;
            position: relative;
            overflow: hidden;
        }

        .card {
            background: #fffef8;
            border-radius: 24px;
            padding: 48px 40px;
            text-align: center;
            max-width: 420px;
            width: 90%;
            position: relative;
            z-index: 1;
            box-shadow: 0 28px 70px rgba(0,0,0,.12);
            animation: fadeIn 0.7s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--coral) 0%, var(--teal) 100%);
            border-radius: 24px 24px 0 0;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(28px) scale(0.97); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        .icon-wrapper {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, rgba(232,93,79,.12) 0%, rgba(45,106,79,.08) 100%);
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
        }

        h2 {
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 28px;
            font-weight: 700;
            color: #2d1f1c;
            margin-bottom: 12px;
        }

        h2 span {
            font-style: italic;
            color: var(--coral);
        }

        .message {
            font-size: 15px;
            color: #9b7b6e;
            margin-bottom: 12px;
            line-height: 1.5;
        }

        .hint {
            background: rgba(232,93,79,.08);
            border-radius: 12px;
            padding: 14px 16px;
            margin: 20px 0 16px;
            font-size: 13px;
            color: var(--coral-dark);
            font-weight: 500;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .button {
            display: inline-block;
            background: linear-gradient(135deg, var(--coral) 0%, var(--coral-dark) 100%);
            color: white;
            text-decoration: none;
            padding: 12px 28px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.2s ease;
            margin-top: 8px;
            box-shadow: 0 4px 12px rgba(232,93,79,.3);
        }

        .button:hover {
            opacity: 0.92;
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(232,93,79,.4);
        }

        .footer-text {
            font-size: 11px;
            color: #b8a89c;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid #f0e4dc;
        }

        .footer-text i {
            color: var(--coral);
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon-wrapper">
            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z" stroke="#e85d4f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M12 8V12M12 16H12.01" stroke="#e85d4f" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
        <h2>Password Reset <span>Successful!</span></h2>
        <p class="message">Your password has been reset successfully.</p>
        <div class="hint">
            <span>🔐</span> You can now log in with your new password.
        </div>
        <a href="{{ route('login') }}" class="button">← Back to Login</a>
        <div class="footer-text">
            <i>🏝️</i> Opol Tourism Monitoring System
        </div>
    </div>
</body>
</html>