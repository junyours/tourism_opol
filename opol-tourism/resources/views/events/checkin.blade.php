<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<title>{{ $event->name }} — Check In | Wonderful Opol</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
:root {
    --teal: #0d9488; --teal-dim: #0f766e;
    --coral: #e85d4f; --coral-dim: #c73e2f;
    --ink: #2d1f1c; --ink3: #9b7b6e;
    --bg: #fff8f7; --white: #ffffff; --border: #f0e4dc;
    --ease: cubic-bezier(.16,1,.3,1);
}
* { margin:0; padding:0; box-sizing:border-box; -webkit-tap-highlight-color:transparent; }
html { overflow-x:hidden; width:100%; }
body {
    font-family:'Inter',sans-serif; background:var(--bg); color:var(--ink);
    -webkit-font-smoothing:antialiased; padding-bottom:28px;
    overflow-x:hidden; width:100%; max-width:100vw;
}
h1,h2 { font-family:'Space Grotesk',sans-serif; }

.hero { position:relative; height:170px; overflow:hidden; background:linear-gradient(135deg,#7a1a1a,#c73e2f); }
.hero img { width:100%; height:100%; object-fit:cover; position:absolute; inset:0; }
.hero::after { content:''; position:absolute; inset:0; background:linear-gradient(to bottom, rgba(0,0,0,.1), rgba(0,0,0,.6)); }
.hero-content { position:absolute; bottom:14px; left:16px; right:16px; z-index:1; }
.hero-title { color:#fff; font-size:1.25rem; font-weight:700; line-height:1.25; word-break:break-word; text-shadow:0 1px 6px rgba(0,0,0,.35); }

/* ── Compact details card ── */
.card { background:var(--white); border-radius:16px; margin:10px 14px; padding:12px 14px; box-shadow:0 6px 20px rgba(0,0,0,.06); position:relative; z-index:2; }
.meta-row { display:flex; align-items:center; gap:9px; padding:7px 0; border-bottom:1px solid var(--border); }
.meta-row:last-of-type { border-bottom:none; }
.meta-row i { color:var(--coral); font-size:.92rem; flex-shrink:0; width:16px; text-align:center; }
.meta-val { font-size:.83rem; color:var(--ink); font-weight:600; word-break:break-word; }
.meta-val .meta-sep { color:var(--ink3); font-weight:400; margin:0 3px; }

.desc-wrap { border-top:1px solid var(--border); margin-top:6px; padding-top:8px; }
.desc { font-size:.8rem; color:var(--ink3); line-height:1.5; }
.desc.clamped { display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.desc-toggle {
    background:none; border:none; color:var(--teal); font-size:.76rem; font-weight:700; padding:4px 0 0;
    cursor:pointer; display:none;
}

.section-title { font-size:.98rem; font-weight:700; margin:16px 14px 8px; display:flex; align-items:center; gap:7px; }
.section-title i { color:var(--teal); }
.section-sub { font-size:.75rem; color:var(--ink3); margin:-4px 14px 10px; }
.section-title-row { display:flex; align-items:center; justify-content:space-between; margin:16px 14px 8px; }
.countdown-badge {
    display:flex; align-items:center; gap:5px; background:rgba(13,148,136,.1); color:var(--teal-dim);
    font-size:.72rem; font-weight:700; padding:5px 10px; border-radius:999px; transition:background-color .3s var(--ease), color .3s var(--ease);
}
.countdown-badge.warn { background:rgba(217,164,6,.15); color:#b8860b; }
.countdown-badge.expired { background:rgba(232,93,79,.15); color:var(--coral-dim); }

/* ── Success / results screen ── */
@keyframes popIn { 0% { transform:scale(.4); opacity:0; } 60% { transform:scale(1.08); } 100% { transform:scale(1); opacity:1; } }
@keyframes fadeUp { from { opacity:0; transform:translateY(8px); } to { opacity:1; transform:translateY(0); } }
@keyframes spin { to { transform:rotate(360deg); } }

.spinner { width:15px; height:15px; border:2.5px solid rgba(255,255,255,.4); border-top-color:#fff; border-radius:50%; display:inline-block; animation:spin .7s linear infinite; vertical-align:-2px; }

.success-hero {
    margin:12px 14px; background:linear-gradient(135deg, var(--coral), var(--teal)); color:#fff;
    border-radius:18px; padding:26px 20px 22px; text-align:center; overflow:hidden; position:relative;
}
.success-check {
    width:56px; height:56px; border-radius:50%; background:rgba(255,255,255,.18); margin:0 auto 12px;
    display:flex; align-items:center; justify-content:center; animation:popIn .55s var(--ease);
}
.success-check i { font-size:1.7rem; }
.success-hero h2 { font-size:1.15rem; margin-bottom:3px; animation:fadeUp .5s var(--ease) .1s both; }
.success-hero p { font-size:.82rem; opacity:.9; animation:fadeUp .5s var(--ease) .18s both; }

.stat-row { display:flex; gap:8px; margin:-14px 14px 14px; position:relative; z-index:2; }
.stat-box {
    flex:1; background:var(--white); border-radius:13px; padding:12px 10px; text-align:center;
    box-shadow:0 6px 16px rgba(0,0,0,.08); animation:fadeUp .45s var(--ease) .22s both;
}
.stat-num { font-family:'Space Grotesk',sans-serif; font-size:1.5rem; font-weight:700; line-height:1; }
.stat-box.new .stat-num { color:var(--teal); }
.stat-box.dup .stat-num { color:#b8860b; }
.stat-label { font-size:.68rem; color:var(--ink3); font-weight:600; margin-top:3px; text-transform:uppercase; letter-spacing:.03em; }

.results-list { margin:0 14px 12px; }
.result-row {
    display:flex; align-items:center; gap:9px; background:var(--white); border:1.5px solid var(--border);
    border-radius:11px; padding:10px 12px; margin-bottom:7px;
    animation:fadeUp .4s var(--ease) both;
}
.result-row.is-dup { border-color:#f3d9a0; background:#fffaf0; }
.result-icon { width:27px; height:27px; border-radius:50%; display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:.85rem; }
.result-icon.new { background:rgba(13,148,136,.12); color:var(--teal); }
.result-icon.dup { background:rgba(217,164,6,.15); color:#b8860b; }
.result-name { font-size:.86rem; font-weight:600; color:var(--ink); flex:1; word-break:break-word; }
.result-tag { font-size:.66rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; flex-shrink:0; }
.result-tag.new { color:var(--teal); }
.result-tag.dup { color:#b8860b; }

.closed-card { margin:12px 14px; background:var(--white); border:1.5px solid var(--border); border-radius:16px; padding:24px 18px; text-align:center; }
.closed-card i { font-size:2rem; margin-bottom:8px; display:block; color:var(--ink3); }
.closed-card h2 { font-size:1rem; margin-bottom:6px; color:var(--ink); }
.closed-card p { font-size:.82rem; color:var(--ink3); line-height:1.5; }

/* ── Form — compact ── */
.person-block { background:var(--white); border:1.5px solid var(--border); border-radius:13px; padding:12px; margin:0 14px 10px; }
.person-block-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:9px; }
.person-block-head span { font-size:.73rem; font-weight:700; color:var(--ink3); text-transform:uppercase; letter-spacing:.04em; }
.remove-btn {
    background:none; border:none; color:var(--coral); font-size:.76rem; font-weight:600; cursor:pointer; padding:4px 7px;
    border-radius:6px; transition:background-color .15s var(--ease);
}
.remove-btn:active { background:rgba(232,93,79,.1); }

.field { margin-bottom:9px; }
.field:last-child { margin-bottom:0; }
.field label { display:block; font-size:.75rem; font-weight:600; color:var(--ink); margin-bottom:5px; }
.field input {
    width:100%; max-width:100%; padding:10px 12px; border:1.5px solid var(--border); border-radius:9px;
    font-size:16px; font-family:inherit; color:var(--ink); background:var(--white);
    transition:border-color .15s var(--ease);
}
/* font-size:16px on inputs specifically — anything smaller makes iOS
   Safari auto-zoom in on focus, which made fields feel "cut off": the
   browser zooms the viewport in on tap and the rest of the layout goes
   off-screen until you zoom back out. 16px is the documented iOS
   threshold that avoids that entirely. */
.field input:focus { outline:none; border-color:var(--teal); }

/* Tap-to-choose chip groups, replacing native <select> — selects render
   wildly differently across mobile browsers (some clip long option
   text, iOS shows its own wheel picker that visually disconnects from
   the page) where a plain button grid is consistent everywhere and is
   a single tap instead of open-picker-then-choose. */
.chip-group { display:grid; grid-template-columns:1fr 1fr; gap:7px; }
.chip {
    padding:9px 8px; border:1.5px solid var(--border); border-radius:9px;
    background:var(--white); color:var(--ink3); font-size:.8rem; font-weight:600; text-align:center;
    cursor:pointer; user-select:none; transition:border-color .15s var(--ease), background-color .15s var(--ease), color .15s var(--ease), transform .1s var(--ease);
}
.chip.active { border-color:var(--teal); background:rgba(13,148,136,.08); color:var(--teal-dim); }
.chip:active { transform:scale(.96); }

.add-btn {
    display:flex; align-items:center; justify-content:center; gap:6px;
    width:calc(100% - 28px); margin:0 14px 12px; padding:11px; border-radius:11px;
    border:1.5px dashed var(--border); background:none; color:var(--teal); font-weight:700;
    font-size:.83rem; cursor:pointer; transition:background-color .15s var(--ease), border-color .15s var(--ease), transform .12s var(--ease);
}
.add-btn:active:not(:disabled) { background:rgba(13,148,136,.06); border-color:var(--teal); transform:scale(.99); }
.add-btn:disabled { opacity:.45; cursor:not-allowed; }
.max-note { text-align:center; font-size:.7rem; color:var(--ink3); margin:-8px 14px 12px; }

.submit-btn {
    display:flex; align-items:center; justify-content:center; gap:8px;
    width:calc(100% - 28px); margin:0 14px; padding:14px; border:none; border-radius:13px;
    background:linear-gradient(135deg, var(--coral), var(--teal)); color:#fff; font-weight:700;
    font-size:.92rem; cursor:pointer; transition:transform .12s var(--ease), box-shadow .15s var(--ease);
    box-shadow:0 4px 14px rgba(232,93,79,.25);
}
.submit-btn:active:not(:disabled) { transform:scale(.98); box-shadow:0 2px 8px rgba(232,93,79,.2); }
.submit-btn:disabled { opacity:.6; }

.error-box { margin:0 14px 10px; padding:9px 13px; background:rgba(232,93,79,.1); border:1px solid rgba(232,93,79,.3); border-radius:9px; color:var(--coral-dim); font-size:.8rem; }
.footer-note { text-align:center; font-size:.7rem; color:var(--ink3); margin-top:16px; padding:0 20px; }
.close-countdown-card { margin:16px 14px 0; text-align:center; padding:16px 14px; background:var(--white); border:1.5px solid var(--border); border-radius:14px; }
.scan-again-btn {
    display:flex; align-items:center; justify-content:center; gap:8px;
    width:calc(100% - 28px); margin:16px 14px 0; padding:14px; border:1.5px solid var(--teal);
    border-radius:13px; background:none; color:var(--teal); font-weight:700; font-size:.9rem; cursor:pointer;
    transition:background-color .15s var(--ease), transform .12s var(--ease);
}
.scan-again-btn:active { background:rgba(13,148,136,.1); transform:scale(.98); }
.close-countdown-ring { position:relative; width:60px; height:60px; margin:0 auto 8px; }
.close-countdown-ring svg { width:60px; height:60px; transform:rotate(-90deg); }
.ring-bg { fill:none; stroke:var(--border); stroke-width:5; }
.ring-fg { fill:none; stroke:var(--coral); stroke-width:5; stroke-linecap:round; stroke-dasharray:163.4; stroke-dashoffset:0; transition:stroke-dashoffset 1s linear; }
.close-countdown-num { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; font-family:'Space Grotesk',sans-serif; font-size:1.15rem; font-weight:700; color:var(--ink); }
.close-countdown-label { font-size:.78rem; font-weight:600; color:var(--ink3); margin-bottom:2px; }

/* ── Country picker (bottom sheet) ── */
.country-btn { width:100%; display:flex; align-items:center; justify-content:space-between; gap:8px; padding:11px 12px; border:1.5px solid var(--border); border-radius:12px; background:#fff; font:inherit; font-size:.88rem; color:var(--ink3); cursor:pointer; text-align:left; }
.country-btn.has-value { color:var(--ink); font-weight:600; border-color:var(--coral); }
.country-btn i { color:var(--ink3); font-size:.8rem; }
.cp-overlay { position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:1000; display:none; align-items:flex-end; justify-content:center; }
.cp-overlay.open { display:flex; }
.cp-sheet { background:#fff; width:100%; max-width:520px; height:75vh; border-radius:20px 20px 0 0; display:flex; flex-direction:column; overflow:hidden; }
.cp-head { display:flex; align-items:center; justify-content:space-between; padding:14px 16px 8px; }
.cp-head h3 { font-family:'Space Grotesk',sans-serif; font-size:1rem; }
.cp-close { background:none; border:none; font-size:1.3rem; color:var(--ink3); cursor:pointer; padding:2px 6px; }
.cp-search { margin:0 16px 8px; padding:11px 12px; border:1.5px solid var(--border); border-radius:12px; font:inherit; font-size:16px; outline:none; }
.cp-search:focus { border-color:var(--coral); }
.cp-list { flex:1; overflow-y:auto; -webkit-overflow-scrolling:touch; padding:0 8px 16px; }
.cp-item { display:block; width:100%; text-align:left; background:none; border:none; font:inherit; font-size:.92rem; color:var(--ink); padding:12px 10px; border-radius:10px; cursor:pointer; }
.cp-item:active, .cp-item.sel { background:rgba(232,93,79,.1); color:var(--coral-dim); font-weight:600; }
.cp-empty { text-align:center; color:var(--ink3); font-size:.85rem; padding:24px 0; }
</style>
</head>
<body>

<div class="cp-overlay" id="cpOverlay" onclick="if(event.target===this)closeCountryPicker()">
    <div class="cp-sheet">
        <div class="cp-head"><h3>Select country</h3><button type="button" class="cp-close" onclick="closeCountryPicker()">&times;</button></div>
        <input type="text" class="cp-search" id="cpSearch" placeholder="Search country" autocomplete="off" oninput="renderCountryList()">
        <div class="cp-list" id="cpList"></div>
    </div>
</div>

<div class="hero">
    @if($event->poster_url)
        <img src="{{ $event->poster_url }}" alt="{{ $event->name }}">
    @endif
    <div class="hero-content">
        <div class="hero-title">{{ $event->name }}</div>
    </div>
</div>

<div class="card">
    <div class="meta-row">
        <i class="bi bi-calendar-event"></i>
        <div class="meta-val">
            {{ $event->start_date->format('M d, Y') }}
            @if(!$event->start_date->isSameDay($event->end_date))
                <span class="meta-sep">–</span>{{ $event->end_date->format('M d, Y') }}
            @endif
        </div>
    </div>
    @if($event->location)
    <div class="meta-row">
        <i class="bi bi-geo-alt"></i>
        <div class="meta-val">{{ $event->location }}@if($event->venue)<span class="meta-sep">·</span>{{ $event->venue }}@endif</div>
    </div>
    @endif
    @if($event->description)
    <div class="desc-wrap">
        <p class="desc clamped" id="eventDesc">{{ $event->description }}</p>
        <button type="button" class="desc-toggle" id="descToggle" onclick="toggleDesc()">Read more</button>
    </div>
    @endif
</div>

@if(session('checked_in'))
    @php
        $results  = session('checkin_results', []);
        $newCount = session('checkin_new_count', 0);
        $dupCount = session('checkin_dup_count', 0);
    @endphp

    <div class="success-hero">
        <div class="success-check">
            <i class="bi bi-check-lg"></i>
        </div>
        <h2>{{ $newCount > 0 ? "You're checked in!" : 'Already checked in' }}</h2>
        <p>{{ $event->name }}</p>
    </div>

    <div class="stat-row">
        <div class="stat-box new">
            <div class="stat-num">{{ $newCount }}</div>
            <div class="stat-label">New Check-in{{ $newCount === 1 ? '' : 's' }}</div>
        </div>
        @if($dupCount > 0)
        <div class="stat-box dup">
            <div class="stat-num">{{ $dupCount }}</div>
            <div class="stat-label">Already Recorded</div>
        </div>
        @endif
    </div>

    <div class="section-title" style="margin-top:4px;"><i class="bi bi-list-check"></i> Who checked in</div>
    <div class="results-list">
        @foreach($results as $i => $r)
        <div class="result-row {{ $r['status'] === 'duplicate' ? 'is-dup' : '' }}" style="animation-delay:{{ 0.28 + $i * 0.06 }}s;">
            <div class="result-icon {{ $r['status'] === 'duplicate' ? 'dup' : 'new' }}">
                <i class="bi {{ $r['status'] === 'duplicate' ? 'bi-arrow-repeat' : 'bi-check-lg' }}"></i>
            </div>
            <div class="result-name">{{ $r['name'] }}</div>
            <div class="result-tag {{ $r['status'] === 'duplicate' ? 'dup' : 'new' }}">
                {{ $r['status'] === 'duplicate' ? 'Already checked in' : 'Checked in' }}
            </div>
        </div>
        @endforeach
    </div>

    @if($deviceLockEnabled)
        <div class="close-countdown-card" id="autoCloseCard">
            <div class="close-countdown-ring">
                <svg viewBox="0 0 60 60">
                    <circle class="ring-bg" cx="30" cy="30" r="26"></circle>
                    <circle class="ring-fg" id="ringFg" cx="30" cy="30" r="26"></circle>
                </svg>
                <span class="close-countdown-num" id="closeCountdown">15</span>
            </div>
            <p class="close-countdown-label" id="autoCloseLabel">Closing automatically…</p>
            <p class="footer-note" style="margin-top:2px;">This device is now locked for this event. To check in another group, use a different phone.</p>
        </div>
    @else
        {{-- Lock is OFF (testing mode) — Scan Again returns to a fresh
             input form on this same device, no cookie set to block it. --}}
        <button type="button" class="scan-again-btn" onclick="window.location.href='{{ route('events.checkin.show', $event->id) }}'">
            <i class="bi bi-qr-code-scan"></i> Scan Again
        </button>
        <p class="footer-note">Testing mode — check-in lock is off, this device can check in again.</p>
    @endif

@elseif($alreadyCheckedInDevice)
    {{-- Persistent lock — this device already successfully checked in
         for this event, so any fresh visit (refresh, reopening the
         page, or rescanning the same QR) lands here instead of the
         input form. There is deliberately no way back to the form from
         this device for this event — UNLESS the lock has since been
         turned off in admin settings, in which case this branch
         wouldn't even be reached (see isDeviceLockEnabled() gating
         $alreadyCheckedInDevice itself). --}}
    <div class="success-hero">
        <div class="success-check">
            <i class="bi bi-check-lg"></i>
        </div>
        <h2>You're all set!</h2>
        <p>Already checked in for {{ $event->name }}</p>
    </div>
    <p class="footer-note">This device is locked for this event. To check in another group, use a different phone.</p>

@elseif(!$checkinOpen && now()->startOfDay()->lt($event->start_date->copy()->startOfDay()))
    <div class="closed-card">
        <i class="bi bi-hourglass-split"></i>
        <h2>Check-in Isn't Open Yet</h2>
        <p>This opens on {{ $event->start_date->format('F j, Y') }}. Come back on the day of the event to check in.</p>
    </div>
@elseif(!$checkinOpen)
    <div class="closed-card">
        <i class="bi bi-flag-fill"></i>
        <h2>This Event Has Ended</h2>
        <p>Check-in closed after {{ $event->end_date->format('F j, Y') }}. Thanks for stopping by!</p>
    </div>
@else
    <div class="section-title-row">
        <div class="section-title" style="margin:0;"><i class="bi bi-person-badge"></i> Participant Details</div>
        <div class="countdown-badge" id="countdownBadge"><i class="bi bi-clock"></i> <span id="countdownText">5:00</span></div>
    </div>
    <p class="section-sub">Tap to add up to 10 people per scan.</p>

    @if($errors->any())
        <div class="error-box">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('events.checkin.store', $event->id) }}" id="checkinForm">
        @csrf
        <input type="hidden" name="session_started_at" value="{{ $sessionStartedAt }}">
        <input type="hidden" name="session_token" value="{{ $sessionToken }}">
        <div id="peopleWrap"></div>
    </form>

    <button type="button" class="add-btn" id="addPersonBtn">
        <i class="bi bi-plus-lg"></i> Add another person
    </button>
    <p class="max-note" id="maxNote" style="display:none;">Maximum of 10 people per check-in.</p>

    <button type="submit" form="checkinForm" class="submit-btn" id="submitBtn">
        <i class="bi bi-check-lg"></i> Check In
    </button>

    <p class="footer-note">Your info is only used to record attendance for this event.</p>
@endif

<script>
// ── Collapsible description ──
function toggleDesc() {
    const desc = document.getElementById('eventDesc');
    const btn = document.getElementById('descToggle');
    const isClamped = desc.classList.toggle('clamped');
    btn.textContent = isClamped ? 'Read more' : 'Show less';
}
(function () {
    const desc = document.getElementById('eventDesc');
    const btn = document.getElementById('descToggle');
    if (!desc || !btn) return;
    // Only show the toggle at all if the text actually overflows 2
    // lines — a short description doesn't need a "Read more" control
    // sitting there doing nothing.
    requestAnimationFrame(() => {
        if (desc.scrollHeight > desc.clientHeight + 2) {
            btn.style.display = 'block';
        }
    });
})();

const MAX_PEOPLE = 10;
let personCount = 0;

// Fixed list of countries for "Foreign Country" — same list the mobile app uses,
// so the same country is always spelled the same way in the reports.
const COUNTRIES = ["Afghanistan", "Albania", "Algeria", "Andorra", "Angola", "Antigua and Barbuda", "Argentina", "Armenia", "Australia", "Austria", "Azerbaijan", "Bahamas", "Bahrain", "Bangladesh", "Barbados", "Belarus", "Belgium", "Belize", "Benin", "Bhutan", "Bolivia", "Bosnia and Herzegovina", "Botswana", "Brazil", "Brunei", "Bulgaria", "Burkina Faso", "Burundi", "Cambodia", "Cameroon", "Canada", "Cape Verde", "Central African Republic", "Chad", "Chile", "China", "Colombia", "Comoros", "Congo", "Costa Rica", "Croatia", "Cuba", "Cyprus", "Czech Republic", "Denmark", "Djibouti", "Dominica", "Dominican Republic", "DR Congo", "Ecuador", "Egypt", "El Salvador", "Equatorial Guinea", "Eritrea", "Estonia", "Eswatini", "Ethiopia", "Fiji", "Finland", "France", "Gabon", "Gambia", "Georgia", "Germany", "Ghana", "Greece", "Grenada", "Guatemala", "Guinea", "Guinea-Bissau", "Guyana", "Haiti", "Honduras", "Hong Kong", "Hungary", "Iceland", "India", "Indonesia", "Iran", "Iraq", "Ireland", "Israel", "Italy", "Ivory Coast", "Jamaica", "Japan", "Jordan", "Kazakhstan", "Kenya", "Kiribati", "Kuwait", "Kyrgyzstan", "Laos", "Latvia", "Lebanon", "Lesotho", "Liberia", "Libya", "Liechtenstein", "Lithuania", "Luxembourg", "Macau", "Madagascar", "Malawi", "Malaysia", "Maldives", "Mali", "Malta", "Marshall Islands", "Mauritania", "Mauritius", "Mexico", "Micronesia", "Moldova", "Monaco", "Mongolia", "Montenegro", "Morocco", "Mozambique", "Myanmar", "Namibia", "Nauru", "Nepal", "Netherlands", "New Zealand", "Nicaragua", "Niger", "Nigeria", "North Korea", "North Macedonia", "Norway", "Oman", "Pakistan", "Palau", "Palestine", "Panama", "Papua New Guinea", "Paraguay", "Peru", "Poland", "Portugal", "Puerto Rico", "Qatar", "Romania", "Russia", "Rwanda", "Saint Kitts and Nevis", "Saint Lucia", "Saint Vincent and the Grenadines", "Samoa", "San Marino", "Sao Tome and Principe", "Saudi Arabia", "Senegal", "Serbia", "Seychelles", "Sierra Leone", "Singapore", "Slovakia", "Slovenia", "Solomon Islands", "Somalia", "South Africa", "South Korea", "South Sudan", "Spain", "Sri Lanka", "Sudan", "Suriname", "Sweden", "Switzerland", "Syria", "Taiwan", "Tajikistan", "Tanzania", "Thailand", "Timor-Leste", "Togo", "Tonga", "Trinidad and Tobago", "Tunisia", "Turkey", "Turkmenistan", "Tuvalu", "Uganda", "Ukraine", "United Arab Emirates", "United Kingdom", "United States", "Uruguay", "Uzbekistan", "Vanuatu", "Vatican City", "Venezuela", "Vietnam", "Yemen", "Zambia", "Zimbabwe", "Other"];
let cpTarget = null;   // the .country-field currently being filled
function openCountryPicker(btn) {
    cpTarget = btn.closest('.country-field');
    document.getElementById('cpSearch').value = '';
    renderCountryList();
    document.getElementById('cpOverlay').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeCountryPicker() {
    document.getElementById('cpOverlay').classList.remove('open');
    document.body.style.overflow = '';
    cpTarget = null;
}
function renderCountryList() {
    const q = document.getElementById('cpSearch').value.trim().toLowerCase();
    const cur = cpTarget ? cpTarget.querySelector('input').value : '';
    const rows = COUNTRIES.filter(c => c.toLowerCase().includes(q));
    document.getElementById('cpList').innerHTML = rows.length
        ? rows.map(c => `<button type="button" class="cp-item${c === cur ? ' sel' : ''}" data-c="${c.replace(/"/g,'&quot;')}">${c}</button>`).join('')
        : '<div class="cp-empty">No country found</div>';
}
document.getElementById('cpList').addEventListener('click', e => {
    const item = e.target.closest('.cp-item');
    if (!item || !cpTarget) return;
    setCountry(cpTarget, item.dataset.c);
    closeCountryPicker();
});
function setCountry(field, value) {
    field.querySelector('input').value = value;
    const btn = field.querySelector('.country-btn');
    btn.querySelector('.country-label').textContent = value || 'Select country';
    btn.classList.toggle('has-value', !!value);
}

// Matches the mobile app's own ORIGIN_OPTIONS values exactly
// (CheckInComponents.tsx) — labels shortened here to fit a 2-per-row
// compact grid, but the underlying values are unchanged.
const ORIGIN_OPTIONS = [
    { value: 'opol',             label: 'Opol' },
    { value: 'misamis_oriental', label: 'Misamis Oriental' },
    { value: 'other_province',   label: 'Other Province' },
    { value: 'foreign',          label: 'Foreign Country' },
];

function addPerson() {
    if (personCount >= MAX_PEOPLE) return;
    personCount++;
    const idx = personCount - 1;
    const wrap = document.getElementById('peopleWrap');
    const block = document.createElement('div');
    block.className = 'person-block';
    block.dataset.idx = idx;
    block.innerHTML = `
        <div class="person-block-head">
            <span>Person ${personCount}</span>
            ${personCount > 1 ? '<button type="button" class="remove-btn" onclick="removePerson(this)">Remove</button>' : ''}
        </div>
        <div class="field">
            <label>Full Name <span style="color:var(--coral)">*</span></label>
            <input type="text" name="people[${idx}][name]" required placeholder="Juan Dela Cruz">
        </div>
        <div class="field">
            <label>Sex <span style="color:var(--coral)">*</span></label>
            <div class="chip-group" data-field="sex">
                <div class="chip" data-value="Male" onclick="selectChip(this, ${idx}, 'sex')">Male</div>
                <div class="chip" data-value="Female" onclick="selectChip(this, ${idx}, 'sex')">Female</div>
            </div>
            <input type="hidden" name="people[${idx}][sex]">
        </div>
        <div class="field">
            <label>Origin <span style="color:var(--coral)">*</span></label>
            <div class="chip-group" data-field="origin">
                ${ORIGIN_OPTIONS.map(o => `<div class="chip" data-value="${o.value}" onclick="selectChip(this, ${idx}, 'origin')">${o.label}</div>`).join('')}
            </div>
            <input type="hidden" name="people[${idx}][origin]">
        </div>
        <div class="field country-field" style="display:none;">
            <label>Which country? <span style="color:var(--coral)">*</span></label>
            <button type="button" class="country-btn" onclick="openCountryPicker(this)"><span class="country-label">Select country</span><i class="bi bi-chevron-down"></i></button>
            <input type="hidden" name="people[${idx}][country]" disabled>
        </div>
    `;
    wrap.appendChild(block);
    renumber();
    updateAddButtonState();
}

// Tap-to-choose: highlights the tapped chip, clears its siblings, and
// writes the value into the hidden input the form actually submits —
// same field name/shape the backend already expects, no server changes
// needed for this UI swap from <select> to chips.
function selectChip(chipEl, idx, fieldName) {
    const group = chipEl.parentElement;
    group.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
    chipEl.classList.add('active');
    const hiddenInput = group.parentElement.querySelector(`input[name="people[${idx}][${fieldName}]"]`);
    if (hiddenInput) hiddenInput.value = chipEl.dataset.value;

    // "Foreign Country" → ask which country; any other origin hides and clears it.
    if (fieldName === 'origin') {
        const countryField = chipEl.closest('.person-block').querySelector('.country-field');
        const countryInput = countryField.querySelector('input');
        const foreign = chipEl.dataset.value === 'foreign';
        countryField.style.display = foreign ? 'block' : 'none';
        countryInput.disabled = !foreign;   // a disabled input is not submitted
        if (!foreign) setCountry(countryField, '');
    }
}

function removePerson(btn) {
    btn.closest('.person-block').remove();
    renumber();
    updateAddButtonState();
}

// Keeps the visible "Person N" labels correct after a removal, without
// needing to also renumber the actual `name="people[idx][...]"` indices
// — PHP's array validation doesn't care about gaps in numeric keys.
function renumber() {
    const blocks = document.querySelectorAll('.person-block');
    blocks.forEach((b, i) => {
        b.querySelector('.person-block-head span').textContent = 'Person ' + (i + 1);
    });
    personCount = blocks.length;
}

function updateAddButtonState() {
    const btn = document.getElementById('addPersonBtn');
    const note = document.getElementById('maxNote');
    if (!btn) return;
    const atMax = personCount >= MAX_PEOPLE;
    btn.disabled = atMax;
    if (note) note.style.display = atMax ? 'block' : 'none';
}

document.getElementById('addPersonBtn')?.addEventListener('click', addPerson);
document.getElementById('checkinForm')?.addEventListener('submit', function (e) {
    // Sex/Origin are chip-based, not native <select required> — a
    // hidden input's own `required` attribute isn't reliably enforced
    // by browsers (they generally won't show validation UI for an
    // invisible field), so this checks explicitly and blocks submit
    // with a clear, visible error instead of relying on that.
    const blocks = document.querySelectorAll('.person-block');
    for (const block of blocks) {
        const sexVal = block.querySelector('input[name*="[sex]"]')?.value;
        const originVal = block.querySelector('input[name*="[origin]"]')?.value;
        if (!sexVal || !originVal) {
            e.preventDefault();
            const label = block.querySelector('.person-block-head span')?.textContent || 'A person';
            showFormError(`${label}: please select Sex and Origin.`);
            block.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }

        // Foreign → the country must be one from the list (case-insensitive).
        if (originVal === 'foreign') {
            const countryInput = block.querySelector('.country-field input');
            const typed = (countryInput?.value || '').trim().toLowerCase();
            const match = COUNTRIES.find(c => c.toLowerCase() === typed);
            if (!match) {
                e.preventDefault();
                const label = block.querySelector('.person-block-head span')?.textContent || 'A person';
                showFormError(`${label}: please select a country.`);
                block.scrollIntoView({ behavior: 'smooth', block: 'center' });
                block.querySelector('.country-btn')?.focus();
                return;
            }
            countryInput.value = match;   // store the exact spelling
        }
    }

    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner"></span> Checking in…';
});

function showFormError(message) {
    let box = document.getElementById('clientErrorBox');
    if (!box) {
        box = document.createElement('div');
        box.id = 'clientErrorBox';
        box.className = 'error-box';
        document.getElementById('checkinForm').insertAdjacentElement('beforebegin', box);
    }
    box.textContent = message;
}

// Start with exactly one person block (the scanner themselves) already present.
if (document.getElementById('peopleWrap')) addPerson();

@if(session('checked_in') && session('checkin_new_count', 0) > 0)
// ── Check-in confirmed: short "ding" + a small vibration ─────────────
// Best effort: browsers only allow sound after the person has touched the
// page, and only Android Chrome can vibrate. If either is blocked, the page
// simply stays silent — nothing else is affected.
(function () {
    try { if (navigator.vibrate) navigator.vibrate([0, 80, 60, 80]); } catch (e) {}

    const AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return;
    let ctx; try { ctx = new AC(); } catch (e) { return; }
    let played = false;

    function ding() {
        if (played || ctx.state !== 'running') return;
        played = true;
        const now = ctx.currentTime;
        [[1318.5, 0.00, 0.30, 0.9], [1975.5, 0.07, 0.24, 0.5]].forEach(([freq, delay, dur, vol]) => {
            const osc = ctx.createOscillator(), gain = ctx.createGain();
            osc.type = 'sine'; osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.0001, now + delay);
            gain.gain.exponentialRampToValueAtTime(vol * 0.35, now + delay + 0.01);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + delay + dur);
            osc.connect(gain); gain.connect(ctx.destination);
            osc.start(now + delay); osc.stop(now + delay + dur + 0.05);
        });
    }

    ctx.resume().then(ding).catch(() => {});
    // If the browser kept it suspended, play on the first touch instead.
    ['pointerdown', 'touchstart', 'click'].forEach(ev =>
        document.addEventListener(ev, () => ctx.resume().then(ding).catch(() => {}), { once: true, passive: true })
    );
})();
@endif

// ── Auto-close after success (15s) ──────────────────────────
// window.close() only works on tabs a script itself opened — a tab
// opened by scanning a QR code (or typing a URL, or tapping a link)
// counts as the user navigating there directly, and most mobile
// browsers silently block scripts from closing those. So this always
// attempts it, but also always falls back to a plain "you can close
// this now" message a moment later — if the close worked, the page is
// simply gone and this fallback code never runs at all; if it didn't
// work (the common case), the person still gets clear guidance instead
// of a countdown that hit zero and did nothing.
(function () {
    const cardEl = document.getElementById('autoCloseCard');
    const labelEl = document.getElementById('autoCloseLabel');
    const countEl = document.getElementById('closeCountdown');
    const ringEl = document.getElementById('ringFg');
    if (!cardEl || !countEl) return;

    const TOTAL = 15;
    const CIRCUMFERENCE = 163.4; // 2 * PI * r(26), matches the SVG circle above
    let remaining = TOTAL;

    const timer = setInterval(() => {
        remaining--;
        countEl.textContent = remaining;
        if (ringEl) ringEl.style.strokeDashoffset = CIRCUMFERENCE * (1 - remaining / TOTAL);

        if (remaining <= 0) {
            clearInterval(timer);
            window.close();
            setTimeout(() => {
                if (labelEl) labelEl.textContent = 'You can close this page now.';
                if (countEl.parentElement) countEl.parentElement.style.display = 'none';
            }, 300);
        }
    }, 1000);
})();

// ── 5-minute session countdown ──────────────────────────────
// Mirrors the server-side check in EventCheckinController::store() —
// this is purely a UX warning so people aren't surprised by a rejected
// submission with no context; the real enforcement happens server-side
// against its own clock, this client timer can't be trusted on its own.
(function () {
    const badge = document.getElementById('countdownBadge');
    const textEl = document.getElementById('countdownText');
    if (!badge || !textEl) return;

    const SESSION_SECONDS = 300;
    const startedAt = {{ $sessionStartedAt ?? 'null' }};
    if (!startedAt) return;

    function tick() {
        const elapsed = Math.floor(Date.now() / 1000) - startedAt;
        const remaining = SESSION_SECONDS - elapsed;

        if (remaining <= 0) {
            textEl.textContent = 'Expired';
            badge.classList.remove('warn');
            badge.classList.add('expired');
            expireForm();
            clearInterval(timerId);
            return;
        }

        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        textEl.textContent = `${m}:${String(s).padStart(2, '0')}`;
        badge.classList.toggle('warn', remaining <= 60);
    }

    function expireForm() {
        const submitBtn = document.getElementById('submitBtn');
        const addBtn = document.getElementById('addPersonBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="bi bi-qr-code-scan"></i> Please scan the QR again';
        }
        if (addBtn) addBtn.disabled = true;
    }

    const timerId = setInterval(tick, 1000);
    tick();
})();
</script>

</body>
</html>