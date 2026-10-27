@extends('layouts.app')

@section('title', 'Login — Opol Tourism')

@push('styles')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;1,500&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
    --coral:      #e85d4f;
    --coral-dark: #c73e2f;
    --coral-glow: rgba(232,93,79,.15);
    --teal:       #2d6a4f;
    --teal-light: #40916c;
    --warm-white: #fefcf8;
    --sand:       #f0ebe0;
    --ink:        #2d1f1c;
    --ink-2:      #5c4038;
    --ink-3:      #9b7b6e;
    --border:     #f0e4dc;
}

html, body { 
    height: 100%; 
    overflow: hidden;
}

.lp-wrap {
    height: 100vh;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Outfit', sans-serif;
    padding: 80px 20px 20px; /* leaves room for the Back button above the card */
    position: relative;
    overflow: hidden;
    background-image: url("{{ asset('storage/images/tribal_bg3.PNG') }}");
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    background-attachment: fixed;
}

.lp-wrap::before {
    content: '';
    position: absolute;
    inset: 0;
    background: rgba(0, 0, 0, 0.2);
    pointer-events: none;
    z-index: 0;
}

.lp-blob { position: absolute; border-radius: 50%; pointer-events: none; z-index: 0; display: none; }

.lp-back-btn {
    position: fixed;
    top: 22px;
    left: 22px;
    z-index: 30;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 5px 20px 5px 5px;
    border: 2px solid transparent;
    border-radius: 999px;
    background:
        linear-gradient(#fffdf8, #fffdf8) padding-box,
        linear-gradient(90deg, #EC1D23, #FDB515, #36B449, #28A9E2) border-box;
    color: #2d1f1c;
    font-family: 'Outfit', sans-serif;
    font-size: 13.5px;
    font-weight: 600;
    letter-spacing: .01em;
    text-decoration: none;
    overflow: hidden;
    box-shadow: 0 10px 22px -10px rgba(0,0,0,.55);
    transition: color .3s ease, box-shadow .3s ease, background .3s ease;
}
.lp-back-ico {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: linear-gradient(135deg, #EC1D23, #c4151b);
    color: #fff;
    font-size: 15px;
    flex-shrink: 0;
}
.lp-back-txt small {
    display: block;
    font-size: 9px;
    font-weight: 600;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: #9b7b6e;
    line-height: 1.1;
    transition: color .3s ease;
}
.lp-back-txt b { display: block; font-weight: 700; line-height: 1.2; }
.lp-back-btn::after {
    content: '';
    position: absolute;
    top: 0; bottom: 0; left: -70%;
    width: 50%;
    pointer-events: none;
    background: linear-gradient(105deg, transparent, rgba(255,255,255,.7), transparent);
    transform: skewX(-20deg);
}
.lp-back-btn:hover {
    color: #fff;
    background:
        linear-gradient(135deg, #EC1D23, #c4151b) padding-box,
        linear-gradient(90deg, #EC1D23, #FDB515, #36B449, #28A9E2) border-box;
    box-shadow: 0 14px 28px -10px rgba(236,29,35,.75), 0 0 0 4px rgba(255,255,255,.25);
}
.lp-back-btn:hover .lp-back-txt small { color: rgba(255,255,255,.85); }
.lp-back-btn:hover .lp-back-ico { background: #fff; color: #EC1D23; }
.lp-back-btn:hover::after { animation: lpShine .75s ease; }
@keyframes lpShine { from { left: -70%; } to { left: 130%; } }
@media (max-width: 768px) {
    .lp-back-btn { top: 12px; left: 12px; padding: 4px 14px 4px 4px; font-size: 12px; gap: 8px; }
    .lp-back-ico { width: 28px; height: 28px; font-size: 13px; }
    .lp-back-txt small { font-size: 8px; }
}

.lp-card {
    display: flex;
    width: 100%;
    max-width: 1100px;
    height: calc(100vh - 100px);
    max-height: 700px;
    min-height: 550px;
    border-radius: 24px;
    overflow: hidden;
    position: relative;
    z-index: 1;
    box-shadow: 0 0 0 1px rgba(232,93,79,.1), 0 28px 70px rgba(0,0,0,.2);
    animation: cardIn .7s cubic-bezier(.22,1,.36,1) both;
}

@keyframes cardIn {
    from { opacity:0; transform:translateY(28px) scale(.97); }
    to   { opacity:1; transform:translateY(0) scale(1); }
}

.lp-left {
    position: relative;
    width: 60%;
    flex-shrink: 0;
    overflow: hidden;
    background: linear-gradient(145deg, #1a3a2a 0%, #2d5a40 100%);
    border-radius: 24px 0 0 24px;
}

.lp-slide-wrap { position:absolute; inset:0; }
.lp-slide { position:absolute; inset:0; opacity:0; transition:opacity 1.4s ease; }
.lp-slide img { width:100%; height:100%; object-fit:cover; }
.lp-slide.active { opacity:1; }
.lp-slide::after {
    content:''; position:absolute; inset:0;
    background: linear-gradient(to top, rgba(0,0,0,.75) 0%, rgba(0,0,0,.15) 50%, transparent 74%);
}

.lp-brand { position:absolute; top:22px; left:22px; z-index:20; display:flex; align-items:center; gap:10px; }
.lp-brand-mark { 
    width: 44px; 
    height: 44px; 
    background: rgba(0,0,0,.4); 
    backdrop-filter: blur(8px);
    border-radius: 50%; 
    display: grid; 
    place-items: center; 
}
.lp-brand-mark img { 
    width: 28px; 
    height: 28px; 
    object-fit: contain; 
}
.lp-brand-name { font-family:'Playfair Display',serif; font-size:15px; color:#fff; font-weight:700; text-shadow: 0 1px 2px rgba(0,0,0,.2); }
.lp-brand-sub { font-size:9px; letter-spacing:.1em; text-transform:uppercase; color:rgba(255,255,255,.6); }

.lp-caption { position:absolute; bottom:36px; left:22px; right:48px; z-index:20; color:#fff; opacity:0; transform:translateY(10px); transition:opacity .65s ease; }
.lp-caption.on { opacity:1; transform:translateY(0); }
.lp-caption-kicker { font-size:9px; font-weight:600; letter-spacing:.15em; text-transform:uppercase; color:var(--coral); margin-bottom:8px; }
.lp-caption-title { font-family:'Playfair Display',serif; font-size:22px; font-weight:700; }
.lp-caption-sub { font-size:11px; font-weight:300; color:rgba(255,255,255,.6); }

.lp-dots { position:absolute; bottom:36px; right:16px; z-index:20; display:flex; flex-direction:column; gap:5px; }
.lp-dot { width:3px; height:3px; border-radius:2px; background:rgba(255,255,255,.3); transition:all .35s ease; cursor:pointer; }
.lp-dot.active { height:18px; background:var(--coral); }
.lp-progress { position:absolute; left:0; bottom:0; height:2px; background:var(--coral); z-index:20; width:0%; }

.lp-right {
    width: 40%;
    background: #fffef8;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 0 24px 20px 24px;
    border-radius: 0 24px 24px 0;
    position: relative;
    overflow-y: auto;
    overflow-x: hidden;
    scrollbar-width: thin;
}

.lp-form-container {
    width: 100%;
    max-width: 300px;
    position: relative;
    z-index: 1;
    overflow: hidden;
}

.lp-form-slider {
    display: flex;
    width: 200%;
    transition: transform 0.5s cubic-bezier(0.4, 0, 0.2, 1);
    transform: translateX(0%);
}

.lp-form-slider.slide-left {
    transform: translateX(-50%);
}

.lp-form-login, .lp-form-forgot {
    width: 50%;
    padding: 0 10px;
}

.lp-right-logo { text-align: center; margin: 0; padding: 0; }
.lp-right-logo-icon { 
    width: 220px;
    height: 220px;
    background: white; 
    border-radius: 50%; 
    display: flex; 
    align-items: center; 
    justify-content: center; 
    margin: 0 auto; 
}
.lp-right-logo-icon img { 
    width: 160px;
    height: 160px;
    object-fit: contain; 
}

.lp-wonderful { text-align: center; margin-bottom: 10px; margin-top: 0; }
.lp-wonderful-title { 
    font-family: 'Playfair Display', serif; 
    font-size: 34px; 
    font-weight: 800; 
    background: linear-gradient(135deg, var(--coral) 0%, var(--teal) 100%); 
    -webkit-background-clip: text; 
    -webkit-text-fill-color: transparent; 
    line-height: 1.2; 
    margin-bottom: 4px; 
}
.lp-wonderful-sub { font-size: 13px; color: var(--ink-3); }

.lp-forgot-heading {
    font-family: 'Playfair Display', serif;
    font-size: 34px;
    font-weight: 800;
    background: linear-gradient(135deg, var(--coral) 0%, var(--teal) 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    text-align: center;
    line-height: 1.2;
    margin-bottom: 8px;
}

.lp-field { margin-bottom: 8px; }
.lp-label { display:block; font-size:11px; font-weight:600; text-transform:uppercase; color:var(--ink-2); margin-bottom: 4px; }
.lp-input-wrap { position:relative; display:flex; align-items:center; }
.lp-input-icon { position:absolute; left:12px; color:var(--ink-3); font-size:14px; pointer-events:none; }
.lp-input { width:100%; padding:10px 36px 10px 36px; border:1.5px solid var(--border); border-radius:10px; font-family:'Outfit',sans-serif; font-size:14px; outline:none; transition:all .2s; background:#fff; }
.lp-input:focus { border-color:var(--coral); box-shadow:0 0 0 3px var(--coral-glow); }

/* Eye toggle button */
.lp-eye-toggle {
    position: absolute;
    right: 10px;
    background: none;
    border: none;
    color: var(--ink-3);
    font-size: 14px;
    cursor: pointer;
    padding: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color .2s;
    z-index: 2;
}
.lp-eye-toggle:hover { color: var(--coral); }

.lp-extras { display:flex; justify-content:space-between; margin-bottom: 10px; margin-top: 4px; }
.lp-remember { display:flex; align-items:center; gap:5px; font-size:12px; color:var(--ink-3); cursor:pointer; }
.lp-remember input { width:13px; height:13px; accent-color:var(--coral); }
.lp-link { font-size:12px; font-weight:600; color:var(--coral); text-decoration:none; cursor:pointer; }
.lp-link:hover { color:var(--coral-dark); text-decoration:underline; }

.lp-submit { width:100%; padding:11px 14px; border:none; border-radius:10px; font-family:'Outfit',sans-serif; font-size:14px; font-weight:600; cursor:pointer; background:linear-gradient(135deg, var(--coral) 0%, var(--coral-dark) 100%); color:#fff; transition:all .2s; box-shadow:0 4px 10px rgba(232,93,79,.25); margin-top: 2px; margin-bottom:0; }
.lp-submit:hover { opacity:.91; transform:translateY(-1px); box-shadow:0 6px 16px rgba(232,93,79,.35); }
.lp-submit:disabled { opacity: 0.6; cursor: not-allowed; transform: none; }

.lp-divider { text-align: center; margin: 5px 0; font-size: 9px; color: var(--ink-3); position: relative; }
.lp-divider::before, .lp-divider::after { content: ''; position: absolute; top: 50%; width: 30%; height: 1px; background: var(--border); }
.lp-divider::before { left: 0; }
.lp-divider::after { right: 0; }

.lp-staff-badge { text-align: center; margin-top: 3px; margin-bottom: 0; font-size: 8px; color: var(--ink-3); }
.lp-staff-badge i { color: var(--coral); }
.lp-mobile-brand { display: none; }

.alert-danger {
    font-size: 11px;
    border-radius: 8px;
    margin-bottom: 5px;
    background: #fee8e8;
    color: #c73e2f;
    padding: 6px 10px;
    border: 1px solid #f0c4c0;
}
.lp-lock {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    border-radius: 8px;
    margin-bottom: 8px;
    background: rgba(232,93,79,.10);
    color: #c73e2f;
    padding: 8px 10px;
    border: 1px solid rgba(232,93,79,.35);
}
.lp-lock i { font-size: 14px; }
.alert-success {
    font-size: 11px;
    border-radius: 8px;
    margin-bottom: 5px;
    background: #e8f5e9;
    color: #2d6a4f;
    padding: 6px 10px;
    border: 1px solid #c8e6c9;
}

@media (max-width: 768px) {
    .lp-wrap { padding: 70px 12px 16px; align-items: flex-start; overflow-y: auto; }
    .lp-card { flex-direction: column; height: auto; max-height: none; min-height: auto; }
    .lp-left { width: 100%; height: 200px; border-radius: 24px 24px 0 0; }
    .lp-right { width: 100%; border-radius: 0 0 24px 24px; padding: 20px; overflow-y: auto; align-items: center; }
    .lp-mobile-brand { display: flex; align-items: center; justify-content: center; gap: 8px; margin-bottom: 12px; }
    .lp-mobile-brand > div:first-child { width: 40px !important; height: 40px !important; }
    .lp-mobile-brand img { width: 25px !important; height: 25px !important; }
    .lp-right-logo { display: none; }
    .lp-wonderful-title { font-size: 24px; }
    .lp-forgot-heading { font-size: 24px; }
    .lp-form-container { max-width: 100%; }
}
</style>
@endpush

@section('content')
<a href="{{ url('/') }}" class="lp-back-btn" aria-label="Back to the Wonderful Opol website">
    <span class="lp-back-ico"><i class="bi bi-house-door-fill"></i></span>
    <span class="lp-back-txt"><small>Back to</small><b>Wonderful Opol</b></span>
</a>
<div class="lp-wrap">
    <div class="lp-card">
        {{-- LEFT: Slideshow with fixed logo --}}
        <div class="lp-left">
            <div class="lp-brand">
                <!-- <div class="lp-brand-mark">
                    <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism Logo">
                </div> -->
                <div>
                    <div class="lp-brand-name"></div>
                    <div class="lp-brand-sub"></div>
                </div>
            </div>
            <div class="lp-slide-wrap" id="lpSlides">
                <div id="lp-skeleton"></div>
            </div>
            <div class="lp-caption" id="lpCaption"></div>
            <div class="lp-dots" id="lpDots"></div>
            <div class="lp-progress" id="lpProgress"></div>
        </div>

        {{-- RIGHT: Login + Forgot Password with Slide --}}
        <div class="lp-right">
            <div class="lp-form-container">
                <div class="lp-form-slider" id="formSlider">
                    
                    {{-- LOGIN FORM --}}
                    <div class="lp-form-login">
                        <div class="lp-mobile-brand">
                            <div style="width:36px;height:36px;border-radius:50%;background:white;display:grid;place-items:center;">
                                <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism Logo" style="width: 22px; height: 22px; object-fit: contain;">
                            </div>
                            <div style="font-family:'Playfair Display',serif;font-size:14px;color:var(--ink);font-weight:700">Opol Tourism</div>
                        </div>
                        
                        {{-- LOGO at top --}}
                        <div class="lp-right-logo">
                            <div class="lp-right-logo-icon">
                                <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism Logo">
                            </div>
                        </div>

                        {{-- Welcome text --}}
                        <div class="lp-wonderful">
                            <h1 class="lp-wonderful-title">Welcome Back!</h1>
                        </div>

                        @if(session('error'))
                            <div class="alert alert-danger py-2" style="margin-bottom:5px;">{{ session('error') }}</div>
                        @endif
                        @if(session('lock_seconds'))
                            <div class="lp-lock" id="lockBox" data-seconds="{{ (int) session('lock_seconds') }}">
                                <i class="bi bi-lock-fill"></i>
                                <span>Too many failed attempts. Try again in <b id="lockTime">--:--</b></span>
                            </div>
                        @elseif($errors->any())
                            <div class="alert alert-danger py-2" style="margin-bottom:5px;">{{ $errors->first() }}</div>
                        @endif

                        <form method="POST" action="{{ route('login') }}" id="loginForm">
                            @csrf
                            <div class="lp-field">
                                <label class="lp-label">Email Address</label>
                                <div class="lp-input-wrap">
                                    <span class="lp-input-icon"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" class="lp-input" placeholder="admin@opol.gov.ph" value="{{ old('email') }}" required>
                                </div>
                            </div>
                            <div class="lp-field">
                                <label class="lp-label">Password</label>
                                <div class="lp-input-wrap">
                                    <span class="lp-input-icon"><i class="bi bi-lock"></i></span>
                                    <input type="password" name="password" id="password" class="lp-input" placeholder="••••••••" required>
                                    <button type="button" class="lp-eye-toggle" id="togglePassword" tabindex="-1">
                                        <i class="bi bi-eye" id="eyeIcon"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="lp-extras">
                                <label class="lp-remember"><input type="checkbox" name="remember"> Remember me</label>
                                <a href="#" class="lp-link" id="forgotLink">Forgot password?</a>
                            </div>
                            <button type="submit" class="lp-submit">Sign in</button>
                        </form>
                        <div class="lp-divider">Staff & Admin Portal</div>
                        <div class="lp-staff-badge">
                            <i class="bi bi-shield-lock"></i> Authorized personnel only
                        </div>
                    </div>

                    {{-- FORGOT PASSWORD FORM --}}
                    <div class="lp-form-forgot">
                        <div class="lp-right-logo">
                            <div class="lp-right-logo-icon">
                                <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism Logo">
                            </div>
                        </div>

                        <h1 class="lp-forgot-heading">Reset Password</h1>
                        <p class="lp-wonderful-sub">Enter your email to reset your password.</p>

                        <div id="forgotMessage"></div>

                        <form method="POST" action="{{ route('password.email') }}" id="forgotForm">
                            @csrf
                            <div class="lp-field">
                                <label class="lp-label">Email Address</label>
                                <div class="lp-input-wrap">
                                    <span class="lp-input-icon"><i class="bi bi-envelope"></i></span>
                                    <input type="email" name="email" id="forgotEmail" class="lp-input" placeholder="your@email.com" required>
                                </div>
                            </div>
                            <button type="submit" class="lp-submit" id="forgotSubmitBtn">Send Reset Link</button>
                        </form>
                        <div class="lp-back-link" style="text-align:center; margin-top:5px">
                            <a href="#" class="lp-link" id="backToLogin">← Back to login</a>
                        </div>
                        <div class="lp-staff-badge" style="margin-top:5px">
                            <i class="bi bi-shield-lock"></i> For staff & administrators only
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let countdownInterval = null;

const slider = document.getElementById('formSlider');
const forgotLink = document.getElementById('forgotLink');
const backToLogin = document.getElementById('backToLogin');

forgotLink?.addEventListener('click', function(e) {
    e.preventDefault();
    slider.classList.add('slide-left');
});

backToLogin?.addEventListener('click', function(e) {
    e.preventDefault();
    slider.classList.remove('slide-left');
});

// ── Login lock countdown (live) ──
(function () {
    const box = document.getElementById('lockBox');
    if (!box) return;
    const btn  = document.querySelector('#loginForm .lp-submit');
    const time = document.getElementById('lockTime');
    let left   = parseInt(box.dataset.seconds, 10) || 0;
    const label = btn ? btn.innerHTML : 'Sign in';

    function render() {
        const m = Math.floor(left / 60), s = String(left % 60).padStart(2, '0');
        time.textContent = m + ':' + s;
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Temporarily locked'; }
    }
    function tick() {
        if (left <= 0) {
            clearInterval(iv);
            box.remove();
            if (btn) { btn.disabled = false; btn.innerHTML = label; }
            return;
        }
        render();
        left--;
    }
    tick();
    const iv = setInterval(tick, 1000);
})();

document.getElementById('loginForm')?.addEventListener('submit', function(e) {
    if (document.getElementById('lockBox')) { e.preventDefault(); return; }
    const btn = this.querySelector('.lp-submit');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Signing in...';
});

// ── Password eye toggle ──
document.getElementById('togglePassword')?.addEventListener('click', function () {
    const input   = document.getElementById('password');
    const icon    = document.getElementById('eyeIcon');
    const isHidden = input.type === 'password';
    input.type    = isHidden ? 'text' : 'password';
    icon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
});

// Custom popup functions
function showCustomPopup(title, message, isSuccess = true, redirectUrl = null) {
    const existingModal = document.querySelector('.custom-popup-modal');
    if (existingModal) existingModal.remove();
    
    const modalHtml = `
        <div class="custom-popup-modal" style="position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(0,0,0,0.5);z-index:9999;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(4px);">
            <div style="background:white;border-radius:20px;max-width:350px;width:90%;padding:28px 24px;text-align:center;box-shadow:0 20px 35px -10px rgba(0,0,0,0.2);animation:fadeInPopup 0.3s ease;">
                <div style="width:60px;height:60px;border-radius:50%;margin:0 auto 16px;display:flex;align-items:center;justify-content:center;background:${isSuccess ? 'rgba(14,159,110,0.1)' : 'rgba(232,93,79,0.1)'}">
                    <i class="bi ${isSuccess ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'}" style="font-size:32px;color:${isSuccess ? '#2d6a4f' : '#c73e2f'}"></i>
                </div>
                <h3 style="font-size:20px;font-weight:700;margin-bottom:8px;color:#1a2e1f;">${title}</h3>
                <p style="font-size:14px;color:#6b8c78;margin-bottom:24px;line-height:1.5;">${message}</p>
                <button onclick="closeCustomPopup(${redirectUrl ? `'${redirectUrl}'` : 'null'})" style="background:linear-gradient(135deg, #e85d4f 0%, #c73e2f 100%);color:white;border:none;border-radius:12px;padding:10px 24px;font-size:14px;font-weight:600;cursor:pointer;width:100%;transition:all 0.2s;">OK</button>
            </div>
        </div>
        <style>
            @keyframes fadeInPopup {
                from { opacity:0; transform:scale(0.95); }
                to { opacity:1; transform:scale(1); }
            }
        </style>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    document.body.style.overflow = 'hidden';
}

function closeCustomPopup(redirectUrl) {
    const modal = document.querySelector('.custom-popup-modal');
    if (modal) modal.remove();
    document.body.style.overflow = '';
    if (redirectUrl) window.location.href = redirectUrl;
}

function displayForgotMessage(message, isError = true) {
    const msgDiv = document.getElementById('forgotMessage');
    if (msgDiv) {
        msgDiv.innerHTML = `<div class="alert ${isError ? 'alert-danger' : 'alert-success'} py-2" style="margin-bottom:10px;">${message}</div>`;
        setTimeout(() => {
            if (msgDiv.firstChild) {
                msgDiv.firstChild.style.opacity = '0';
                setTimeout(() => { msgDiv.innerHTML = ''; }, 500);
            }
        }, 5000);
    }
}

function startCountdown(seconds, btn) {
    if (countdownInterval) clearInterval(countdownInterval);
    btn.disabled = true;
    let remaining = seconds;
    function updateButton() {
        if (remaining <= 0) {
            clearInterval(countdownInterval);
            btn.disabled = false;
            btn.innerHTML = 'Send Reset Link';
            countdownInterval = null;
        } else {
            btn.innerHTML = `Wait ${remaining} seconds...`;
            remaining--;
        }
    }
    updateButton();
    countdownInterval = setInterval(updateButton, 1000);
}

document.getElementById('forgotForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    const btn = document.getElementById('forgotSubmitBtn');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Sending...';
    
    const formData = new FormData(this);
    
    try {
        const response = await fetch(this.action, {
            method: 'POST',
            body: formData,
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        
        const data = await response.json();
        
        if (response.ok && data.status) {
            showCustomPopup(
                'Reset Link Sent!', 
                'Password reset link has been sent to your email. Please check your inbox and spam folder.',
                true,
                '{{ route("login") }}'
            );
        } else if (data.message) {
            const message = data.message;
            displayForgotMessage(message, true);
            const secondsMatch = message.match(/(\d+)\s*seconds?/);
            if (secondsMatch) {
                startCountdown(parseInt(secondsMatch[1]), btn);
            } else {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        } else {
            displayForgotMessage('Failed to send reset link. Please try again.', true);
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    } catch (error) {
        displayForgotMessage('An error occurred. Please try again.', true);
        btn.disabled = false;
        btn.innerHTML = originalText;
    }
});

// Slideshow
(function () {
    const slidesWrap = document.getElementById('lpSlides');
    const dotsWrap   = document.getElementById('lpDots');
    const caption    = document.getElementById('lpCaption');
    const skeleton   = document.getElementById('lp-skeleton');
    const progress   = document.getElementById('lpProgress');
    if (!slidesWrap) return;

    const INTERVAL = 4000;
    let slides = [], current = 0, timer = null;

    function buildSlide(s) {
        const el = document.createElement('div');
        el.className = 'lp-slide';
        el.innerHTML = `<img src="${s.image_url}" alt="${s.title}" loading="lazy">`;
        return el;
    }

    function showCaption(s) {
        caption.classList.remove('on');
        setTimeout(() => {
            caption.innerHTML = `
                ${s.tag ? `<div class="lp-caption-kicker">${s.tag}</div>` : ''}
                <div class="lp-caption-title">${s.title}</div>
                ${s.subtitle ? `<div class="lp-caption-sub">${s.subtitle}</div>` : ''}`;
            caption.classList.add('on');
        }, 220);
    }

    function goTo(n) {
        if (!slides.length) return;
        const els  = slidesWrap.querySelectorAll('.lp-slide');
        const dots = dotsWrap.querySelectorAll('.lp-dot');
        els[current].classList.remove('active');
        dots[current].classList.remove('active');
        current = (n + slides.length) % slides.length;
        els[current].classList.add('active');
        dots[current].classList.add('active');
        showCaption(slides[current]);
        if (progress) {
            progress.style.transition = 'none'; progress.style.width = '0%';
            requestAnimationFrame(() => {
                progress.style.transition = `width ${INTERVAL}ms linear`; progress.style.width = '100%';
            });
        }
    }

    function startAuto() { clearInterval(timer); timer = setInterval(() => goTo(current + 1), INTERVAL); }

    fetch('/api/auth/login-slides/web')
        .then(r => r.json())
        .then(data => {
            if (skeleton) skeleton.remove();
            if (!data || !data.length) return;
            slides = data;
            slides.forEach((s, i) => {
                const el = buildSlide(s);
                if (i === 0) el.classList.add('active');
                slidesWrap.appendChild(el);
                const dot = document.createElement('button');
                dot.className = 'lp-dot' + (i === 0 ? ' active' : '');
                dot.addEventListener('click', () => { goTo(i); clearInterval(timer); startAuto(); });
                dotsWrap.appendChild(dot);
            });
            showCaption(slides[0]);
            if (slides.length > 1) startAuto();
        })
        .catch(() => { if (skeleton) skeleton.remove(); });
})();
</script> 
@endpush