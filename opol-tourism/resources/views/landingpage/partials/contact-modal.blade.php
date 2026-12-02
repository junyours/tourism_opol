{{-- resources/views/landingpage/partials/contact-modal.blade.php
     Contact Us popup. Opened by any element with [data-open-contact].
     Edit the numbers/emails in the $contactGroups array below.
     Rows with an empty 'href' value are NOT shown, so no fake numbers appear. --}}
@php
    $contactGroups = [
        [
            'title' => 'Emergency', 'icon' => 'bi-exclamation-triangle-fill', 'color' => '#EC1D23', 'urgent' => true,
            'items' => [
                ['label' => 'National Emergency Hotline', 'sub' => 'Police, fire, medical',  'text' => '911', 'href' => 'tel:911'],
                ['label' => 'Philippine Red Cross',       'sub' => 'Ambulance & rescue',     'text' => '143', 'href' => 'tel:143'],
                ['label' => 'PNP Hotline',                'sub' => 'Philippine National Police', 'text' => '117', 'href' => 'tel:117'],
                ['label' => 'NDRRMC Operations Center',   'sub' => 'Disaster response',      'text' => '(02) 8911-1406', 'href' => 'tel:+63289111406'],
                // ↓ fill these in with Opol's real numbers (leave href '' to hide)
                ['label' => 'Opol MDRRMO',                'sub' => 'Local disaster & rescue', 'text' => '', 'href' => ''],
                ['label' => 'Opol Police Station',        'sub' => 'Local police',           'text' => '', 'href' => ''],
                ['label' => 'Opol Fire Station (BFP)',    'sub' => 'Local fire response',    'text' => '', 'href' => ''],
            ],
        ],
        [
            'title' => 'Other public hotlines', 'icon' => 'bi-telephone-fill', 'color' => '#28A9E2', 'urgent' => false,
            'items' => [
                ['label' => 'DOH Health Hotline',     'sub' => 'Health concerns',  'text' => '1555', 'href' => 'tel:1555'],
                ['label' => 'DOT Tourist Hotline',    'sub' => 'Department of Tourism', 'text' => '1-3-3', 'href' => 'tel:133'],
                ['label' => 'Opol Municipal Hall',    'sub' => 'Local government', 'text' => '',     'href' => ''],
                ['label' => 'Opol Rural Health Unit', 'sub' => 'Local health',     'text' => '',     'href' => ''],
            ],
        ],
        [
            'title' => 'Opol Tourism', 'icon' => 'bi-compass-fill', 'color' => '#36B449', 'urgent' => false,
            'items' => [
                ['label' => 'Contact number', 'sub' => 'Opol Tourism Office', 'text' => '0977 108 7973', 'href' => 'tel:+639771087973'],
                ['label' => 'Email',          'sub' => 'Opol Tourism Office', 'text' => 'Opol.Tourism.Office@gmail.com', 'href' => 'mailto:Opol.Tourism.Office@gmail.com'],
            ],
        ],
    ];
@endphp

<div class="cu-backdrop" id="contactModal" role="dialog" aria-modal="true" aria-labelledby="cuTitle" aria-hidden="true">
    <div class="cu-card">
        <div class="cu-head">
            <div>
                <h3 id="cuTitle">Contact us</h3>
                <p>Tap a number to call, or an email to write.</p>
            </div>
            <button type="button" class="cu-x" id="cuClose" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="cu-body">
            @foreach($contactGroups as $g)
                @php $items = array_values(array_filter($g['items'], fn ($i) => !empty($i['href']) && !empty($i['text']))); @endphp
                @if(count($items))
                <section class="cu-group {{ $g['urgent'] ? 'cu-urgent' : '' }}" style="--gc:{{ $g['color'] }}">
                    <h4><i class="bi {{ $g['icon'] }}"></i> {{ $g['title'] }}</h4>
                    @foreach($items as $i)
                        <a class="cu-row" href="{{ $i['href'] }}">
                            <span class="cu-lbl">{{ $i['label'] }}@if(!empty($i['sub']))<small>{{ $i['sub'] }}</small>@endif</span>
                            <span class="cu-val">{{ $i['text'] }}</span>
                        </a>
                    @endforeach
                </section>
                @endif
            @endforeach
            <p class="cu-note"><i class="bi bi-info-circle"></i> In an emergency, call 911 first.</p>
        </div>
    </div>
</div>

<style>
/* footer "Contact us" button — looks like the other footer links */
.footer-links .cu-open { font:inherit; font-family:var(--font-text); font-size:.8rem; color:var(--mist); background:none; border:0; padding:0; cursor:pointer; display:inline-flex; align-items:center; gap:6px; transition:color var(--dur-base) var(--ease); }
.footer-links .cu-open:hover { color:var(--glow-teal); }
.footer-links .cu-open i { color:#EC1D23; }
@media (max-width:900px) {
    .footer-links .cu-open { padding:8px 16px; border:1.5px solid var(--line); border-radius:999px; font-weight:600; font-size:.82rem; color:var(--foam); background:#fff; }
}

/* popup */
html.cu-lock, html.cu-lock body { overflow:hidden; }
.cu-backdrop { position:fixed; inset:0; z-index:3000; display:none; align-items:center; justify-content:center; padding:12px; background:rgba(32,10,8,.62); overscroll-behavior:contain; }
.cu-backdrop.open { display:flex; }
.cu-card { position:relative; width:min(520px,100%); max-height:calc(100svh - 24px); display:flex; flex-direction:column; background:#fffdf8; border-radius:20px; box-shadow:0 30px 80px -20px rgba(0,0,0,.6); overflow:hidden; color:#222; animation:cuIn .55s cubic-bezier(.34,1.4,.5,1) both; }
@keyframes cuIn { from { opacity:0; transform:translateY(-50px) rotate(-3deg) scale(.92); } to { opacity:1; transform:none; } }
.cu-card::before { content:''; height:8px; flex:none; background:linear-gradient(90deg,#EC1D23 0 25%,#FDB515 25% 50%,#36B449 50% 75%,#28A9E2 75%); }
.cu-head { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; padding:18px 22px 12px; }
.cu-head h3 { font-family:var(--font-title); font-size:1.6rem; font-weight:800; margin:0; color:#222; }
.cu-head p { margin:2px 0 0; font-size:.82rem; color:#5f6368; }
.cu-x { flex:none; width:38px; height:38px; border-radius:50%; border:0; cursor:pointer; background:#EC1D23; color:#fff; display:flex; align-items:center; justify-content:center; box-shadow:0 8px 16px -6px rgba(0,0,0,.5); transition:transform .3s var(--ease), background .2s; }
.cu-x:hover { background:#222; transform:rotate(90deg); }
.cu-body { overflow-y:auto; padding:4px 22px 22px; overscroll-behavior:contain; -webkit-overflow-scrolling:touch; }
.cu-group { margin-top:16px; }
.cu-group h4 { display:flex; align-items:center; gap:8px; margin:0 0 8px; font-family:var(--font-text); font-size:.78rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:var(--gc); }
.cu-row { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:11px 14px; margin-bottom:8px; border-radius:14px; background:#fff; border:1.5px solid rgba(34,34,34,.1); border-left:5px solid var(--gc); color:#222; text-decoration:none; transition:transform .25s var(--ease), box-shadow .25s, border-color .2s; }
.cu-row:hover, .cu-row:focus-visible { transform:translateX(4px); box-shadow:0 12px 22px -16px var(--gc); border-color:var(--gc); outline:none; }
.cu-lbl { font-weight:700; font-size:.9rem; line-height:1.25; }
.cu-lbl small { display:block; font-weight:500; font-size:.74rem; color:#5f6368; margin-top:2px; }
.cu-val { flex:none; font-family:var(--font-title); font-weight:800; font-size:1rem; color:var(--gc); text-align:right; overflow-wrap:anywhere; }
.cu-urgent .cu-row { background:#fdeaea; border-color:transparent; border-left-color:#EC1D23; }
.cu-urgent .cu-val { font-size:1.15rem; }
.cu-note { margin:16px 0 0; font-size:.78rem; color:#5f6368; display:flex; gap:6px; align-items:center; }
.cu-note i { color:#EC1D23; }
@media (min-width:600px) { .cu-card { max-height:min(86vh,760px); } }
@media (max-width:520px) { .cu-val { font-size:.9rem; } .cu-head h3 { font-size:1.4rem; } }
@media (prefers-reduced-motion:reduce) { .cu-card { animation:none; } }

/* ── calmer look: neutral everywhere, red only for Emergency ── */
.cu-card { background:#fff; }
.cu-card::before { height:4px; background:#EC1D23; }
.cu-x { background:#f1f3f5; color:#222; box-shadow:none; }
.cu-x:hover { background:#222; color:#fff; }
.cu-group { --gc:#5f6368 !important; }
.cu-group h4 { color:#5f6368; }
.cu-row { border-left:1.5px solid rgba(34,34,34,.1); }
.cu-row:hover, .cu-row:focus-visible { border-color:#222; box-shadow:0 8px 18px -14px rgba(0,0,0,.4); }
.cu-val { color:#222; }
.cu-urgent { --gc:#EC1D23 !important; }
.cu-urgent h4 { color:#EC1D23; }
.cu-urgent .cu-row { background:#fff5f5; border-color:rgba(236,29,35,.18); }
.cu-urgent .cu-val { color:#EC1D23; }
.cu-urgent .cu-row:hover { border-color:#EC1D23; }
.cu-note i { color:#5f6368; }

/* ── compact, no-scroll layout ── */
.cu-card { width:min(660px,100%); max-height:none; overflow:visible; border-radius:16px; }
.cu-card::before { border-radius:16px 16px 0 0; }
.cu-head { padding:12px 16px 4px; align-items:center; }
.cu-head h3 { font-size:1.25rem; }
.cu-head p { display:none; }
.cu-x { width:32px; height:32px; font-size:.85rem; }
.cu-body { overflow:visible; padding:0 16px 12px; columns:2; column-gap:16px; }
.cu-group { break-inside:avoid; margin-top:10px; }
.cu-group h4 { margin:0 0 5px; font-size:.7rem; }
.cu-row { padding:6px 10px; margin-bottom:4px; border-radius:10px; gap:8px; }
.cu-lbl { font-size:.78rem; line-height:1.15; }
.cu-lbl small { display:none; }
.cu-val { font-size:.84rem; }
.cu-urgent .cu-val { font-size:.9rem; }
.cu-note { column-span:all; margin:8px 0 0; font-size:.72rem; }
.cu-row:hover, .cu-row:focus-visible { transform:none; }

/* phones: one column, still no scrolling */
@media (max-width:600px) {
    .cu-backdrop { padding:8px; }
    .cu-body { columns:1; padding:0 12px 10px; }
    .cu-group { margin-top:7px; }
    .cu-row { padding:5px 9px; margin-bottom:3px; }
    .cu-lbl { font-size:.74rem; }
    .cu-val { font-size:.78rem; }
    .cu-head { padding:10px 12px 2px; }
}
/* softer numbers */
.cu-val, .cu-urgent .cu-val { font-family:var(--font-text); font-weight:600; letter-spacing:0; font-size:.8rem; }
.cu-lbl { font-weight:600; }
/* very short screens only: tiny safety net so nothing is cut off */
@media (max-height:520px) { .cu-card { max-height:calc(100svh - 16px); overflow-y:auto; } }
</style>

<script>
(function () {
    var modal = document.getElementById('contactModal'); if (!modal) return;
    // move to <body> so no section's overflow/stacking can clip it
    if (modal.parentNode !== document.body) document.body.appendChild(modal);
    var root = document.documentElement, last = null;
    function open() { last = document.activeElement; modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); root.classList.add('cu-lock'); document.getElementById('cuClose').focus(); }
    function close() { modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); root.classList.remove('cu-lock'); if (last && last.focus) last.focus(); }
    document.addEventListener('click', function (e) { if (e.target.closest('[data-open-contact]')) { e.preventDefault(); open(); } });
    document.getElementById('cuClose').addEventListener('click', close);
    modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('open')) close(); });
    modal.addEventListener('touchmove', function (e) { if (!e.target.closest('.cu-body')) e.preventDefault(); }, { passive: false });
})();
</script>