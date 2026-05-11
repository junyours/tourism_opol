@extends('layouts.app')

@section('title', 'Change Password — Opol Tourism')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;1,500&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }

:root {
    --coral: #e85d4f;
    --coral-dark: #c73e2f;
    --teal: #2d6a4f;
    --warm-white: #fefcf8;
    --ink: #2d1f1c;
    --ink-2: #5c4038;
    --ink-3: #9b7b6e;
    --border: #f0e4dc;
}

html, body {
    height: 100%;
    overflow: hidden;
}

.rp-wrap {
    height: 100vh;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Outfit', sans-serif;
    padding: 20px;
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(ellipse 80% 60% at 10% 15%, rgba(232,93,79,.15) 0%, transparent 55%),
        radial-gradient(ellipse 70% 70% at 88% 85%, rgba(45,106,79,.12) 0%, transparent 55%),
        radial-gradient(ellipse 55% 55% at 50% 50%, rgba(232,93,79,.08) 0%, transparent 70%),
        linear-gradient(145deg, #fdf5ef 0%, #f8ebe2 45%, #fdf5ef 100%);
    background-attachment: fixed;
}

.rp-card {
    width: 100%;
    max-width: 450px;
    background: #fffef8;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 28px 70px rgba(0,0,0,.12);
    animation: fadeIn .7s ease both;
    position: relative;
    z-index: 1;
}

@keyframes fadeIn {
    from { opacity:0; transform:translateY(20px); }
    to   { opacity:1; transform:translateY(0); }
}

.rp-top-strip { height: 5px; background: linear-gradient(90deg, var(--coral), var(--teal)); }
.rp-body { padding: 40px; }

/* Logo Section */
.rp-logo-section { text-align: center; margin-bottom: 20px; }
.rp-logo-wrapper {
    width: 100px;
    height: 100px;
    background: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 12px;
}
.rp-logo-wrapper img { width: 65px; height: 65px; object-fit: contain; }
.rp-logo-section h2 {
    font-family: 'Playfair Display', serif;
    font-size: 22px;
    font-weight: 800;
    background: linear-gradient(135deg, var(--coral) 0%, var(--teal) 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    margin: 0;
}
.rp-logo-section p { font-size: 9px; color: var(--ink-3); letter-spacing: 1.5px; margin-top: 4px; text-transform: uppercase; }

/* Heading */
.rp-heading {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 800;
    background: linear-gradient(135deg, var(--coral) 0%, var(--teal) 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    text-align: center;
    margin-bottom: 8px;
    line-height: 1.2;
}

.rp-sub {
    font-size: 13px;
    color: var(--ink-3);
    text-align: center;
    margin-bottom: 24px;
    line-height: 1.5;
}

/* Form fields */
.rp-field { margin-bottom: 16px; }
.rp-label { display: block; font-size: 11px; font-weight: 600; text-transform: uppercase; color: var(--ink-2); margin-bottom: 6px; letter-spacing: 0.5px; }

.rp-input-wrap { position: relative; display: flex; align-items: center; }
.rp-input-icon { position: absolute; left: 14px; color: var(--ink-3); font-size: 14px; z-index: 1; }
.rp-input {
    width: 100%;
    padding: 12px 42px 12px 42px;
    border: 1.5px solid var(--border);
    border-radius: 12px;
    font-family: 'Outfit', sans-serif;
    font-size: 14px;
    outline: none;
    transition: all .2s;
    background: #fff;
}
.rp-input:focus { border-color: var(--coral); box-shadow: 0 0 0 3px rgba(232,93,79,.15); }

.rp-toggle {
    position: absolute;
    right: 14px;
    background: none;
    border: none;
    color: var(--ink-3);
    cursor: pointer;
    font-size: 14px;
    padding: 0;
    line-height: 1;
}
.rp-toggle:hover { color: var(--coral); }

/* Match indicator */
.rp-match {
    font-size: 11px;
    margin-top: 5px;
    display: none;
    align-items: center;
    gap: 5px;
}
.rp-match.show { display: flex; }
.rp-match.ok  { color: var(--teal); }
.rp-match.bad { color: var(--coral); }

.rp-submit {
    width: 100%;
    padding: 12px 16px;
    border: none;
    border-radius: 12px;
    font-family: 'Outfit', sans-serif;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    background: linear-gradient(135deg, var(--coral) 0%, var(--coral-dark) 100%);
    color: #fff;
    transition: all .2s;
    box-shadow: 0 4px 12px rgba(232,93,79,.25);
    margin-bottom: 20px;
}
.rp-submit:hover:not(:disabled) { opacity: .92; transform: translateY(-1px); box-shadow: 0 6px 18px rgba(232,93,79,.35); }
.rp-submit:disabled { opacity: .65; cursor: not-allowed; }

.rp-back {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 500;
    color: var(--coral);
    text-decoration: none;
    padding: 8px;
    transition: color .2s;
}
.rp-back:hover { color: var(--coral-dark); text-decoration: underline; }

.alert-danger {
    background: #fee8e8;
    color: var(--coral-dark);
    padding: 12px;
    border-radius: 10px;
    font-size: 12px;
    margin-bottom: 20px;
    border: 1px solid #f0c4c0;
}
</style>
@endpush

@section('content')
<div class="rp-wrap">
    <div class="rp-card">
        <div class="rp-top-strip"></div>
        <div class="rp-body">

            {{-- Logo --}}
            <div class="rp-logo-section">
                <div class="rp-logo-wrapper">
                    <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism Logo">
                </div>
                <h2>Opol Tourism</h2>
                <p>Monitoring System</p>
            </div>

            <h1 class="rp-heading">Change Your<br>Password</h1>
            <p class="rp-sub">Your account requires a password change<br>before you can continue.</p>

            @if($errors->any())
                <div class="alert-danger">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('password.change.update') }}" id="changeForm">
                @csrf

                {{-- New Password --}}
                <div class="rp-field">
                    <label class="rp-label">New Password</label>
                    <div class="rp-input-wrap">
                        <span class="rp-input-icon"><i class="bi bi-lock"></i></span>
                        <input type="password" name="password" id="newPassword"
                               class="rp-input" placeholder="Minimum 8 characters" required autofocus>
                        <button type="button" class="rp-toggle" onclick="togglePass('newPassword','eyeNew')">
                            <i class="bi bi-eye" id="eyeNew"></i>
                        </button>
                    </div>
                </div>

                {{-- Confirm Password --}}
                <div class="rp-field">
                    <label class="rp-label">Confirm Password</label>
                    <div class="rp-input-wrap">
                        <span class="rp-input-icon"><i class="bi bi-lock"></i></span>
                        <input type="password" name="password_confirmation" id="confirmPassword"
                               class="rp-input" placeholder="Re-enter new password" required>
                        <button type="button" class="rp-toggle" onclick="togglePass('confirmPassword','eyeConfirm')">
                            <i class="bi bi-eye" id="eyeConfirm"></i>
                        </button>
                    </div>
                    <div class="rp-match" id="matchIndicator">
                        <i class="bi" id="matchIcon"></i>
                        <span id="matchText"></span>
                    </div>
                </div>

                <button type="submit" class="rp-submit" id="changeBtn">
                    <i class="bi bi-check-circle me-1"></i> Save &amp; Continue
                </button>
            </form>

            <a href="{{ route('login') }}" class="rp-back">
                <i class="bi bi-arrow-left"></i> Back to login
            </a>

        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function togglePass(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon  = document.getElementById(iconId);
    input.type     = input.type === 'text' ? 'password' : 'text';
    icon.className = input.type === 'text' ? 'bi bi-eye-slash' : 'bi bi-eye';
}

// Live password match indicator
const newPass  = document.getElementById('newPassword');
const confPass = document.getElementById('confirmPassword');
const indicator = document.getElementById('matchIndicator');
const matchIcon = document.getElementById('matchIcon');
const matchText = document.getElementById('matchText');

confPass.addEventListener('input', function () {
    if (!confPass.value) {
        indicator.classList.remove('show', 'ok', 'bad');
        return;
    }
    const match = newPass.value === confPass.value;
    indicator.classList.add('show');
    indicator.classList.toggle('ok',  match);
    indicator.classList.toggle('bad', !match);
    matchIcon.className = match ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill';
    matchText.textContent = match ? 'Passwords match' : 'Passwords do not match';
});

document.getElementById('changeForm')?.addEventListener('submit', function () {
    const btn = document.getElementById('changeBtn');
    btn.disabled  = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Saving...';
});
</script>
@endpush