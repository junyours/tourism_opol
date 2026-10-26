@font-face { font-family:'Montserrat'; src:url("{{ asset('fonts/Montserrat.woff2') }}") format('woff2'); font-weight:100 900; font-style:normal; font-display:swap; }

:root {
    /* White + red theme. The variable NAMES are unchanged (so every rule
       below keeps working) — --void is now white, --foam is the dark text
       colour, and the old "teal" accent variables now hold the app red. */
    --void:       #f2eae4;
    --void-rgb:   242,234,228;
    --depth:      #eae0d9;
    --depth-2:    #e1d4cb;
    --glow-teal:  #d6453d;
    --glow-teal-rgb: 214,69,61;
    --glow-teal-dim: #b3322b;
    --glow-coral: #c73e2f;
    --glow-coral-rgb: 199,62,47;
    --foam:       #2a1512;
    --mist:       #6e5652;
    --line:       rgba(120,40,35,0.14);
    --shadow-strong: rgba(120,30,25,.22);
    --shadow-soft:   rgba(120,30,25,.3);
    /* Shared motion tokens — one easing curve, used everywhere, so every
       transition on the page feels like it belongs to the same hand.
       Fast enough that UI feedback (buttons, dropdown, hovers) reads as
       instant response rather than decoration. */
    --ease: cubic-bezier(.16,1,.3,1);
    --dur-fast: 120ms;
    --dur-base: 200ms;
    --dur-slow: 400ms;
}
body { transition:background-color var(--dur-slow) var(--ease), color var(--dur-slow) var(--ease); }
* { margin:0; padding:0; box-sizing:border-box; }
html { scroll-behavior:smooth; }
body {
    background:var(--void);
    color:var(--foam);
    font-family: sans-serif;
    -webkit-font-smoothing:antialiased;
    overflow-x:hidden;
}
h1,h2,h3,h4 { font-family: sans-serif; letter-spacing:-0.01em; }
.mono { font-family: monospace; }
a { color:inherit; text-decoration:none; }

.stack-wrap { position:relative; }
.stack-panel {
    position:sticky; top:0; height:100vh; overflow-y:auto; overflow-x:hidden;
    background:rgba(var(--void-rgb),0.96);
    display:flex; flex-direction:column; justify-content:center;
    transform-origin:center top;
    will-change:transform, filter;
    transition:background-color var(--dur-slow) var(--ease);
    scrollbar-width:none;
    -ms-overflow-style:none;
}
.stack-panel::-webkit-scrollbar { display:none; }
/* Sits as a SIBLING of .stack-panel (not a descendant), with its own
   independent position:sticky matching the same 100vh/top:0 behavior.
   This is deliberate: .stack-panel gets a scroll-driven scale-down
   transform (the "zoom out" effect between sections) — if the video
   were a CHILD of that scaling panel, it would shrink right along with
   it while the sticky viewport slot around it stayed full-size,
   leaving a growing black gap at the bottom as you scroll. Living
   outside that transform entirely means it always fills the full
   sticky slot, regardless of how much the panel's own content is
   currently scaled down. */
.hero-sticky-media {
    position:sticky; top:0; height:calc(100vh - 60px); z-index:0;
    margin-bottom:-100vh; pointer-events:none;
    overflow:hidden;
    /* Deliberately 28px SHORTER than the full 100vh sticky slot it
       occupies (margin-bottom still gives back the full 100vh for
       layout purposes — only this element's own box is shorter). That
       leaves a small gap at the bottom where nothing renders, through
       which the NEXT section's own sticky-media (already positioned to
       start at that same point, sitting at a higher z-index) shows
       through naturally. This creates a "peek of what's next" depth
       effect without scaling anything wider (which caused the earlier
       horizontal-scroll bug) and without any section's media
       overlapping ITSELF (which made static photos look duplicated). */
}
.stack-panel .section { padding-top:20px; padding-bottom:20px; }

@media (max-width:900px) {
    .stack-panel { position:static; height:auto; overflow:visible; transform:none !important; filter:none !important; }
    .stack-wrap { height:auto !important; }

    /* FIX: .hero-sticky-media was left untouched here, still
       position:sticky with a -100vh bottom margin meant only for the
       desktop parallax/stacking trick. On mobile, .stack-wrap becomes
       height:auto but this element kept sticking and yanking the
       following content up by ~100vh via its negative margin, causing
       sections/backgrounds to overlap. Turning it into a normal
       in-flow banner fixes the overlap. */
    .hero-sticky-media {
        position:relative;
        top:auto;
        height:60vh;
        margin-bottom:0;
    }
}

img { max-width:100%; display:block; }

#particleField { position:fixed; inset:0; z-index:0; pointer-events:none; opacity:0.55; transition:opacity var(--dur-slow) var(--ease); }

.nav {
    position:fixed; top:0; left:0; right:0; z-index:100;
    display:flex; align-items:center; justify-content:space-between;
    padding:22px 5vw;
    transition:background var(--dur-slow) var(--ease), backdrop-filter var(--dur-slow) var(--ease), padding var(--dur-slow) var(--ease), border-color var(--dur-slow) var(--ease);
    border-bottom:1px solid transparent;
}
.nav.scrolled {
    background:rgba(var(--void-rgb),0.75);
    backdrop-filter:blur(16px);
    -webkit-backdrop-filter:blur(16px);
    padding:14px 5vw;
    border-bottom-color:var(--line);
}
.nav-brand { display:flex; align-items:center; gap:10px; font-family:sans-serif; font-weight:700; font-size:1.05rem; color:var(--foam); }
.nav-brand-logo { width:28px; height:28px; object-fit:contain; }
.nav-brand-dot { width:9px; height:9px; border-radius:50%; background:var(--glow-teal); box-shadow:0 0 12px 3px var(--glow-teal); animation:pulse 2.6s ease-in-out infinite; }
@keyframes pulse { 0%,100%{opacity:1;transform:scale(1);} 50%{opacity:.6;transform:scale(.8);} }
.nav-right { position:relative; display:flex; align-items:center; gap:10px; }
/* ── Background music speaker button — same visual weight/shape as
   nav-settings-btn beside it, deliberately not part of the dropdown
   since it's a single-tap action, not a menu. ── */
.nav-music-btn {
    width:40px; height:40px; border-radius:12px; border:1.5px solid var(--line);
    background:var(--depth); color:var(--mist); font-size:1.1rem; cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    transition:border-color var(--dur-fast) var(--ease), color var(--dur-fast) var(--ease), background var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease);
}
.nav-music-btn:hover { border-color:var(--glow-teal); color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),0.06); }
.nav-music-btn:active { transform:scale(.92); }
.nav-music-btn.state-playing { color:var(--glow-teal); border-color:var(--glow-teal); }
.nav-settings-btn {
    width:40px; height:40px; border-radius:12px; border:1.5px solid var(--line);
    background:var(--depth); color:var(--mist); font-size:1.1rem; cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    transition:border-color var(--dur-fast) var(--ease), color var(--dur-fast) var(--ease), background var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease);
}
.nav-settings-btn:hover, .nav-settings-btn.open { border-color:var(--glow-teal); color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),0.06); }
.nav-settings-btn:active { transform:scale(.92); }
.nav-dropdown {
    position:absolute; top:calc(100% + 10px); right:0; min-width:220px;
    background:var(--depth); border:1px solid var(--line); border-radius:14px;
    padding:8px; box-shadow:0 20px 50px -12px var(--shadow-strong);
    opacity:0; visibility:hidden; transform:translateY(-6px) scale(.98);
    transition:opacity var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease), visibility var(--dur-fast);
}
.nav-dropdown.open { opacity:1; visibility:visible; transform:translateY(0) scale(1); }
.dropdown-item {
    display:flex; align-items:center; gap:10px; width:100%; text-align:left;
    padding:10px 12px; border-radius:9px; font-size:.83rem; font-weight:500;
    color:var(--foam); background:none; border:none; cursor:pointer;
    transition:background var(--dur-fast) var(--ease);
}
.dropdown-item i { color:var(--glow-teal); font-size:.95rem; width:16px; text-align:center; }
.dropdown-item:hover { background:rgba(var(--glow-teal-rgb),0.08); color:var(--foam); }
.dropdown-item-muted { color:var(--mist); }
.dropdown-item-muted i { color:var(--mist); }
.dropdown-item-muted:hover { color:var(--foam); }
.dropdown-divider { height:1px; background:var(--line); margin:6px 4px; }

/* Video/photo now live at the PANEL level (#panel1), not scoped to
   just the .hero text container — they need to visually cover the
   stats strip below Hero too, not stop right where the heading/buttons
   end. .hero itself is now just a flex container for the text content,
   no longer responsible for its own background or bounding box. */
.hero {
    position:relative; display:flex; flex-direction:column;
    align-items:center; justify-content:center; text-align:center;
    padding:70px 6vw 24px; z-index:1;
}
.hero::before {
    content:''; position:absolute; inset:0;
    background:
        radial-gradient(ellipse 60% 50% at 50% 0%, rgba(var(--glow-teal-rgb),0.05), transparent 60%),
        radial-gradient(ellipse 40% 40% at 80% 90%, rgba(var(--glow-coral-rgb),0.03), transparent 60%);
    pointer-events:none;
}
.hero-panel-photo-bg { position:absolute; inset:0; z-index:0; transform:scale(1.02); }
.section-panel-photo-bg { position:absolute; inset:0; z-index:0; background-size:cover; background-position:center; transform:scale(1.02); }
.hero-bg-video {
    position:absolute; inset:0; width:100%; height:100%;
    object-fit:cover; z-index:0;
    transform:translateZ(0) scale(1.02);
    will-change:transform;
    backface-visibility:hidden;
}
.hero-bg-video-overlay {
    position:absolute; inset:0; z-index:0;
    /* More evenly-spaced stops than a simple 3-stop gradient — a sudden
       change in the gradient's slope (even without a color jump) is
       still perceptible as a faint band where the rate of darkening
       visibly changes. */
    background:linear-gradient(180deg,
        rgba(var(--void-rgb),.5) 0%,
        rgba(var(--void-rgb),.58) 25%,
        rgba(var(--void-rgb),.68) 50%,
        rgba(var(--void-rgb),.8) 75%,
        rgba(var(--void-rgb),.92) 100%);
}
#panel1 > *:not(.hero-bg-video):not(.hero-bg-video-overlay):not(.hero-panel-photo-bg) { position:relative; z-index:1; }
.hero-eyebrow {
    display:inline-flex; align-items:center; gap:8px;
    font-family:monospace; font-size:.72rem; letter-spacing:.12em; text-transform:uppercase;
    color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),0.08); border:1px solid var(--line);
    padding:7px 16px; border-radius:999px; margin-bottom:18px;
}
.hero h1 {
    font-size:clamp(2rem, 4.6vw, 3.4rem); font-weight:700; line-height:1.08; color:var(--foam);
    max-width:19ch; margin-bottom:16px;
}
.hero h1 em { font-style:normal; color:var(--glow-teal); }
.hero-sub { font-size:clamp(.92rem,1.6vw,1.05rem); color:var(--mist); max-width:52ch; line-height:1.55; margin-bottom:26px; }
.hero-actions { display:flex; align-items:center; gap:18px; flex-wrap:wrap; justify-content:center; }
.btn-primary {
    font-family:sans-serif; font-weight:600; font-size:.92rem; color:var(--void);
    background:var(--glow-teal); padding:16px 34px; border-radius:999px; display:inline-flex; align-items:center; gap:10px;
    transition:box-shadow var(--dur-base) var(--ease), transform var(--dur-fast) var(--ease);
}
.btn-primary:hover { box-shadow:0 0 34px 6px rgba(var(--glow-teal-rgb),.5); transform:translateY(-2px); color:var(--void); }
.btn-primary:active { transform:translateY(0) scale(.97); transition-duration:var(--dur-fast); }
.btn-ghost {
    font-family:sans-serif; font-weight:600; font-size:.92rem; color:var(--foam);
    border:1.5px solid var(--line); padding:15px 30px; border-radius:999px; display:inline-flex; align-items:center; gap:8px;
    transition:border-color var(--dur-base) var(--ease), background var(--dur-base) var(--ease), transform var(--dur-fast) var(--ease);
}
.btn-ghost:hover { border-color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),0.06); color:var(--foam); }
.btn-ghost:active { transform:scale(.97); }

.stats {
    position:relative; z-index:1; display:grid; grid-template-columns:repeat(4,1fr);
    width:100%; max-width:1100px; margin:0 auto; padding:0 6vw 30px; gap:16px;
}
.stat-item { text-align:center; }
.stat-val { font-family:monospace; font-size:clamp(1.5rem,2.8vw,2.1rem); font-weight:700; color:var(--glow-teal); line-height:1; }
.stat-lbl { font-size:.68rem; color:var(--mist); text-transform:uppercase; letter-spacing:.08em; margin-top:6px; }

.reveal { opacity:0; transform:translateY(32px); filter:blur(5px); transition:opacity .65s var(--ease), transform .65s var(--ease), filter .65s var(--ease); }
.reveal.visible { opacity:1; transform:translateY(0); filter:blur(0); }
.reveal-delay-1.visible { transition-delay:.1s; }
.reveal-delay-2.visible { transition-delay:.2s; }
.reveal-delay-3.visible { transition-delay:.3s; }
.reveal-delay-4.visible { transition-delay:.4s; }

/* ── Reusable section background media ── generalized version of the
   hero's photo/video-background pattern, so About, Highlights, Spots,
   and Get the App can each optionally carry the same text-only / photo
   / video treatment instead of it being hero-exclusive. */
.section-media-bg { position:relative; overflow:hidden; }
/* Same idea as .section-media-bg but for the full-height .stack-panel
   wrapper instead of the .section itself — the section's own box is
   only as tall as its content, so a background applied there doesn't
   reach the full viewport the way Hero's does. .stack-panel is already
   position:sticky (a positioned value), so this deliberately skips
   position/overflow — setting position:relative here would silently
   override and break the sticky scroll effect for that panel. */
.panel-media-bg > *:not(.section-bg-video):not(.section-bg-video-overlay):not(.section-bg-video-overlay-flat) { position:relative; z-index:1; }
.section-bg-video { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:0; transform:translateZ(0) scale(1.02); will-change:transform; backface-visibility:hidden; }
.section-bg-video-overlay {
    position:absolute; inset:0; z-index:0;
    background:linear-gradient(180deg, rgba(var(--void-rgb),.6) 0%, rgba(var(--void-rgb),.82) 60%, var(--void) 100%);
}
/* Flat-tone variant for panel-level backgrounds (About/Highlights/
   Spots) — these fill a whole standalone 100vh panel rather than
   fading into content below them within the same panel like Hero
   does, so fading down to a fully solid color partway through just
   hides a big chunk of the actual photo/video for no reason. */
.section-bg-video-overlay-flat {
    position:absolute; inset:0; z-index:0;
    background:linear-gradient(rgba(var(--void-rgb),.58), rgba(var(--void-rgb),.7));
}
.section-media-bg > *:not(.section-bg-video):not(.section-bg-video-overlay) { position:relative; z-index:1; }

.section { position:relative; z-index:1; width:100%; padding:110px 6vw; max-width:1280px; margin:0 auto; }
.section-eyebrow { font-family:monospace; font-size:.7rem; letter-spacing:.14em; text-transform:uppercase; color:var(--glow-coral); margin-bottom:10px; display:flex; align-items:center; gap:10px; }
.section-eyebrow::before { content:''; width:22px; height:1px; background:var(--glow-coral); }
.section h2 { font-size:clamp(1.7rem,3.4vw,2.5rem); font-weight:700; color:var(--foam); max-width:18ch; margin-bottom:14px; }
.section-lede { font-size:.98rem; color:var(--mist); max-width:58ch; line-height:1.55; margin-bottom:28px; }

.about-copy { max-width:70ch; margin-bottom:28px; }
.about-copy p { color:var(--mist); line-height:1.6; font-size:.94rem; margin-bottom:10px; }
.about-copy p strong { color:var(--foam); font-weight:600; }
.terrain-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:16px; }
.terrain-card {
    position:relative; background:linear-gradient(155deg, var(--depth), var(--depth-2));
    border:1px solid var(--line); border-radius:16px; padding:20px 18px;
    transition:border-color var(--dur-base) var(--ease), transform var(--dur-base) var(--ease);
}
.terrain-card:hover { border-color:var(--glow-teal); transform:translateY(-6px) scale(1.015); }
.terrain-icon { width:36px; height:36px; border-radius:10px; background:rgba(var(--glow-teal-rgb),.1); display:flex; align-items:center; justify-content:center; color:var(--glow-teal); font-size:1.1rem; margin-bottom:12px; }
.terrain-card h4 { font-size:.98rem; color:var(--foam); margin-bottom:5px; }
.terrain-card p { font-size:.8rem; color:var(--mist); line-height:1.5; }

.carousel-wrap {
    position:relative; width:100%; height:360px; display:flex; align-items:center; justify-content:center;
    perspective:1400px; margin-bottom:20px;
    touch-action:pan-y;
    user-select:none;
}
.carousel-track { position:relative; width:100%; height:100%; transform-style:preserve-3d; }
.carousel-card {
    position:absolute; top:50%; left:50%; width:250px; height:330px;
    margin:-165px 0 0 -125px;
    border-radius:18px; overflow:hidden; border:1px solid var(--line); background:var(--depth);
    cursor:pointer;
    transition:transform .55s var(--ease), opacity .55s var(--ease), filter var(--dur-slow) var(--ease);
    transform-style:preserve-3d;
}
.carousel-card img, .carousel-card video { width:100%; height:100%; object-fit:cover; display:block; pointer-events:none; }
.carousel-fallback { width:100%; height:100%; display:flex; align-items:center; justify-content:center; background:linear-gradient(155deg,var(--depth),var(--depth-2)); }
.carousel-fallback i { font-size:2.6rem; color:var(--glow-teal); filter:drop-shadow(0 0 12px rgba(var(--glow-teal-rgb),.5)); }
.carousel-play-badge {
    position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
    width:52px; height:52px; border-radius:50%; background:rgba(var(--void-rgb),.55); backdrop-filter:blur(4px);
    display:flex; align-items:center; justify-content:center; pointer-events:none;
}
.carousel-play-badge i { color:#fff; font-size:1.4rem; margin-left:3px; }
.carousel-caption {
    position:absolute; left:0; right:0; bottom:0; padding:14px;
    background:linear-gradient(to top, rgba(var(--void-rgb),.95) 20%, transparent);
    pointer-events:none;
}
.carousel-caption-title { font-family:sans-serif; font-weight:700; font-size:.85rem; color:var(--foam); }
.carousel-caption-desc { font-size:.72rem; color:var(--mist); margin-top:3px; line-height:1.4; }
.carousel-arrow {
    position:absolute; top:50%; transform:translateY(-50%); z-index:50;
    width:42px; height:42px; border-radius:50%; border:1.5px solid var(--line);
    background:var(--depth); opacity:.9; color:var(--foam);
    display:flex; align-items:center; justify-content:center; cursor:pointer; font-size:1.1rem;
    transition:border-color var(--dur-fast) var(--ease), background var(--dur-fast) var(--ease), opacity var(--dur-fast) var(--ease);
}
.carousel-arrow:hover { border-color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),.12); opacity:1; }
.carousel-arrow:active { transform:translateY(-50%) scale(.9); }
.carousel-arrow-left { left:0; }
.carousel-arrow-right { right:0; }
.carousel-dots { display:flex; justify-content:center; gap:7px; }
.carousel-dot { width:7px; height:7px; border-radius:50%; border:none; background:var(--line); cursor:pointer; transition:all var(--dur-base) var(--ease); padding:0; }
.carousel-dot.active { width:22px; border-radius:4px; background:var(--glow-teal); }
.carousel-dot:active { transform:scale(.85); }

/* Event carousel card badges + details modal */
.event-card-badges { position:absolute; top:12px; left:12px; right:12px; z-index:2; display:flex; justify-content:space-between; align-items:flex-start; pointer-events:none; }
.event-badge { font-family:monospace; font-size:.62rem; font-weight:600; letter-spacing:.03em; padding:4px 9px; border-radius:999px; text-transform:uppercase; backdrop-filter:blur(6px); }
.event-badge-type-event { background:rgba(0,0,0,.6); color:#5eead4; border:1px solid rgba(94,234,212,.4); }
.event-badge-type-activity { background:rgba(0,0,0,.6); color:#ffffff; border:1px solid rgba(255,255,255,.35); }
.event-badge-status-ongoing { background:rgba(0,0,0,.6); color:#34d399; border:1px solid rgba(52,211,153,.4); }
.event-badge-status-upcoming { background:rgba(0,0,0,.6); color:#fbbf24; border:1px solid rgba(251,191,36,.4); }

.events-modal { position:fixed; inset:0; background:rgba(var(--void-rgb),0.94); backdrop-filter:blur(8px); z-index:1000; display:none; align-items:center; justify-content:center; padding:5vw; }
.events-modal.open { display:flex; }
.events-modal-inner { position:relative; width:100%; max-width:640px; max-height:86vh; overflow-y:auto; background:var(--depth); border-radius:20px; border:1px solid var(--line); }
.events-modal-close { position:absolute; top:14px; right:14px; z-index:3; width:38px; height:38px; border-radius:50%; background:rgba(var(--void-rgb),.55); backdrop-filter:blur(6px); border:1px solid var(--line); color:var(--foam); font-size:1.1rem; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:color var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease); }
.events-modal-close:hover { color:var(--glow-teal); }
.events-modal-close:active { transform:scale(.85); }
.events-modal-photo-slider { position:relative; width:100%; height:260px; overflow:hidden; background:linear-gradient(155deg,var(--depth),var(--depth-2)); }
.events-modal-photo-track { display:flex; width:100%; height:100%; transition:transform .35s var(--ease); }
.events-modal-photo-track img { width:100%; height:260px; object-fit:cover; flex-shrink:0; display:block; }
.events-modal-slider-arrow { position:absolute; top:50%; transform:translateY(-50%); width:34px; height:34px; border-radius:50%; background:rgba(var(--void-rgb),.5); backdrop-filter:blur(6px); border:1px solid var(--line); color:var(--foam); display:flex; align-items:center; justify-content:center; cursor:pointer; z-index:2; transition:background-color var(--dur-fast) var(--ease), border-color var(--dur-fast) var(--ease); }
.events-modal-slider-arrow:hover { border-color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),.15); }
.events-modal-slider-arrow-left { left:12px; }
.events-modal-slider-arrow-right { right:12px; }
.events-modal-slider-dots { position:absolute; bottom:12px; left:0; right:0; display:flex; justify-content:center; gap:6px; z-index:2; }
.events-modal-slider-dot { width:6px; height:6px; border-radius:50%; border:none; background:rgba(255,255,255,.4); cursor:pointer; padding:0; transition:all var(--dur-fast) var(--ease); }
.events-modal-slider-dot.active { width:18px; border-radius:3px; background:var(--glow-teal); }
.events-modal-photo { width:100%; height:260px; object-fit:cover; display:block; background:linear-gradient(155deg,var(--depth),var(--depth-2)); }
.events-modal-photo-fallback { width:100%; height:260px; display:flex; align-items:center; justify-content:center; font-size:3rem; color:var(--glow-teal); background:linear-gradient(155deg,var(--depth),var(--depth-2)); }
.events-modal-body { padding:28px 30px 32px; }
.events-modal-badges { display:flex; gap:8px; margin-bottom:14px; }
.events-modal-title { font-family:sans-serif; font-weight:700; font-size:1.5rem; color:var(--foam); margin-bottom:16px; line-height:1.25; }
.events-modal-row { display:flex; align-items:flex-start; gap:12px; margin-bottom:14px; }
.events-modal-row i { color:var(--glow-teal); font-size:1rem; margin-top:2px; flex-shrink:0; width:18px; text-align:center; }
.events-modal-row-label { font-size:.68rem; color:var(--mist); text-transform:uppercase; letter-spacing:.04em; font-family:monospace; margin-bottom:2px; }
.events-modal-row-value { font-size:.92rem; color:var(--foam); font-weight:500; }
.events-modal-desc { font-size:.88rem; color:var(--mist); line-height:1.7; margin-top:18px; padding-top:18px; border-top:1px solid var(--line); }

.video-lightbox { position:fixed; inset:0; background:rgba(var(--void-rgb),0.94); backdrop-filter:blur(8px); z-index:1000; display:none; align-items:center; justify-content:center; padding:5vw; }
.video-lightbox.open { display:flex; }
.video-lightbox-inner { position:relative; width:100%; max-width:900px; aspect-ratio:16/9; background:var(--depth); border-radius:16px; overflow:hidden; border:1px solid var(--line); }
.video-lightbox-inner iframe { width:100%; height:100%; border:none; }
.video-lightbox-close { position:absolute; top:-46px; right:0; background:none; border:none; color:var(--foam); font-size:1.3rem; cursor:pointer; padding:8px; transition:color var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease); }
.video-lightbox-close:hover { color:var(--glow-teal); }
.video-lightbox-close:active { transform:scale(.85); }

.spots-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:22px; }
.spot-card {
    position:relative; border-radius:18px; overflow:hidden; aspect-ratio:3/4;
    border:1px solid var(--line); background:var(--depth);
    transition:transform var(--dur-base) var(--ease), border-color var(--dur-base) var(--ease);
}
.spot-card:hover { transform:translateY(-8px) scale(1.01); border-color:var(--glow-teal); }
.spot-card img { width:100%; height:100%; object-fit:cover; transition:transform .6s var(--ease); opacity:.8; }
.spot-card:hover img { transform:scale(1.08); opacity:1; }
.spot-ph { width:100%; height:100%; display:flex; align-items:center; justify-content:center; font-size:2.6rem; background:linear-gradient(155deg,var(--depth),var(--depth-2)); }
.spot-overlay { position:absolute; inset:0; background:linear-gradient(to top, rgba(var(--void-rgb),0.94) 0%, rgba(var(--void-rgb),0.2) 55%, transparent 80%); display:flex; flex-direction:column; justify-content:flex-end; padding:22px; }
.spot-name { font-family:sans-serif; font-weight:600; font-size:1.02rem; color:var(--foam); margin-bottom:4px; }
.spot-meta { font-size:.74rem; color:var(--glow-teal); font-family:monospace; display:flex; align-items:center; gap:5px; }

.app-band {
    position:relative; z-index:1; margin:0 6vw 24px; padding:0;
    border-radius:28px; overflow:hidden;
    background:linear-gradient(155deg, var(--depth), var(--depth-2));
    border:1px solid var(--line);
}
/* Simpler than the section backgrounds — .app-band is a plain,
   non-scrolling card (not part of the sticky-scale panel mechanic), so
   a normal absolutely-positioned child contained by overflow:hidden is
   all that's needed here, no sticky-sibling trick required. */
.app-band-card-bg { position:absolute; inset:0; z-index:0; }
.app-band-card-bg-video { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:0; }
.app-band-card-bg-overlay { position:absolute; inset:0; z-index:0; background:linear-gradient(155deg, rgba(var(--void-rgb),.35), rgba(var(--void-rgb),.55)); }
.app-band > *:not(.app-band-card-bg):not(.app-band-card-bg-video):not(.app-band-card-bg-overlay) { position:relative; z-index:1; }
.app-band-inner { display:grid; grid-template-columns:1.3fr 1fr; align-items:center; gap:0; }
.app-copy { padding:40px 44px; }
.app-copy h2 { margin-bottom:16px; }
.app-copy p { color:var(--mist); font-size:1rem; line-height:1.7; max-width:42ch; margin-bottom:28px; }
.app-features { display:flex; flex-direction:column; gap:12px; margin-bottom:8px; }
.app-feature { display:flex; align-items:center; gap:10px; font-size:.85rem; color:var(--foam); }
.app-feature i { color:var(--glow-teal); font-size:1rem; }
.app-qr-side {
    position:relative; padding:56px; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:18px;
    background:radial-gradient(ellipse 80% 80% at 50% 50%, rgba(var(--glow-teal-rgb),.08), transparent 70%);
    border-left:1px solid var(--line);
}
.app-qr-box { background:#ffffff; padding:16px; border-radius:16px; box-shadow:0 0 40px rgba(var(--glow-teal-rgb),.25); }
.app-qr-box img { width:150px; height:150px; display:block; }
.app-qr-label { font-family:monospace; font-size:.7rem; color:var(--mist); text-align:center; letter-spacing:.04em; }
.app-qr-label strong { color:var(--glow-teal); display:block; font-size:.78rem; margin-bottom:4px; }

.footer { position:relative; z-index:20; border-top:1px solid var(--line); padding:26px 6vw 20px; background:var(--void); }
.footer-row { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px; margin-bottom:30px; }
.footer-brand { display:flex; align-items:center; gap:10px; font-family:sans-serif; font-weight:700; }
.footer-links { display:flex; gap:26px; flex-wrap:wrap; }
.footer-links a { font-size:.8rem; color:var(--mist); transition:color var(--dur-base) var(--ease); }
.footer-links a:hover { color:var(--glow-teal); }
.footer-support a { display:inline-flex; align-items:center; gap:6px; }
.footer-fine { font-size:.72rem; color:var(--mist); opacity:.6; font-family:monospace; }

@media(max-width:900px) {
    .stats { grid-template-columns:repeat(2,1fr); row-gap:36px; }
    .terrain-grid { grid-template-columns:1fr; }
    .spots-grid { grid-template-columns:repeat(2,1fr); }
    .carousel-wrap { height:360px; }
    .carousel-card { width:230px; height:310px; margin:-155px 0 0 -115px; }
    .app-band-inner { grid-template-columns:1fr; }
    .app-qr-side { border-left:none; border-top:1px solid var(--line); }
    .app-copy { padding:44px 32px; }
    .section { padding:70px 6vw; }
}
@media(max-width:520px) {
    .spots-grid { grid-template-columns:1fr; }
    .carousel-wrap { height:300px; }
    .carousel-card { width:190px; height:260px; margin:-130px 0 0 -95px; }
    .carousel-arrow { width:36px; height:36px; font-size:1rem; }
}

@media (prefers-reduced-motion: reduce) {
    .reveal { transition:none; opacity:1; transform:none; filter:none; }
    #particleField { display:none; }
    .nav-brand-dot { animation:none; }
    html { scroll-behavior:auto; }
}

a:focus-visible, button:focus-visible { outline:2px solid var(--glow-teal); outline-offset:3px; border-radius:4px; }/* ═══ SOFT-WHITE THEME: warm cream background (never screen-white), red
   accents on icons/buttons. Legacy variable names now hold these colors. ═══ */
html { scrollbar-gutter:auto; }
.stack-panel { box-shadow:0 -10px 24px -18px rgba(60,30,25,.18); }
#panel2, #panel4, #panel6 { background:rgba(234,224,217,.97); }
#panel1::before { display:none; }
.hero::before { background:none; }
.btn-ghost { border-color:rgba(var(--glow-teal-rgb),.4); color:var(--glow-teal-dim); }
.btn-ghost:hover { color:var(--glow-teal-dim); background:rgba(var(--glow-teal-rgb),.08); border-color:var(--glow-teal); }
.nav.scrolled { box-shadow:0 8px 28px -14px rgba(120,50,40,.3); }
.hero-bg-video-overlay, .section-bg-video-overlay, .section-bg-video-overlay-flat, .app-band-card-bg-overlay { background:none !important; }
/* No veil over photos/videos. Wherever a photo is behind the content, switch that area to
   light text + translucent dark "glass" cards so it stays readable without any overlay. */
#panel1[style*="transparent"], .stack-panel[style*="transparent"], .app-band:has(.app-band-card-bg),
body:has(#panel1[style*="transparent"]) .nav:not(.scrolled) {
    --foam:#fff7f3; --mist:#f3e6e0; --line:rgba(255,255,255,.28);
    --depth:rgba(34,12,9,.50); --depth-2:rgba(34,12,9,.62); --void-rgb:8,6,6; --void:#080606;
    --glow-teal:#ff6a5c; --glow-teal-rgb:255,106,92; --glow-teal-dim:#ff8b7f;
}
#panel1[style*="transparent"] h1, #panel1[style*="transparent"] .hero-sub, .stack-panel[style*="transparent"] .section > h2,
.stack-panel[style*="transparent"] .section > p { text-shadow:0 2px 18px rgba(0,0,0,.55); }
.hero-eyebrow, .btn-ghost { backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px); }
:is(#panel1[style*="transparent"], .stack-panel[style*="transparent"], .app-band) .btn-primary { background:#d6453d; color:#fff; }
:is(#panel1[style*="transparent"], .stack-panel[style*="transparent"], .app-band) .btn-ghost { color:#fff; border-color:rgba(255,255,255,.65); background:rgba(255,255,255,.1); }
.btn-primary { color:#fff; }
#particleField { opacity:.12; }
.carousel-play-badge { background:rgba(var(--glow-teal-rgb),.9); }
.events-modal, .video-lightbox { background:rgba(32,10,8,.74); }
.video-lightbox-close { color:#fff; }
.events-modal-close, .events-modal-slider-arrow { color:#fff; background:rgba(0,0,0,.45); }
.event-badge-type-event { color:#ffb3aa; border-color:rgba(255,179,170,.45); }

/* The map band is SOFT WHITE (warm off-white, not screen-white) sitting
   between the dark sections. These variables are scoped to the map and its
   popup only, so the rest of the page keeps its original look. */
.map-wrap, .app-prompt, .om-modal, .om-lightbox {
    --foam:#2a1512; --mist:#6b5a56; --line:rgba(120,40,35,.14);
    --depth:#eae0d9; --om-card:#f8f3ee; --glow-teal-dim:#c73e2f;
}
/* ═══════════════════════════════════════════════════════════
   OPOL MAP — highlighted section. In "focus mode" the card goes
   full-screen and the rest of the page is dimmed and disabled.
   ═══════════════════════════════════════════════════════════ */
.map-wrap {
    position:relative; z-index:2; min-height:100vh; display:flex; align-items:center; scroll-margin-top:0;
    background:#ebe2db;
}
body.map-focus .map-wrap { z-index:900; }
html.map-locked, html.map-locked body { overflow:hidden; }
.map-section { width:100%; max-width:1280px; margin:0 auto; padding:78px 5vw 22px; }
.map-head h2 { font-size:clamp(1.4rem,2.4vw,1.9rem); font-weight:700; color:var(--foam); max-width:none; margin-bottom:6px; }
.map-head .section-lede { margin-bottom:12px; font-size:.9rem; }
.map-head .section-eyebrow, .map-head .eyebrow { margin-bottom:4px; }

.om-slot { position:relative; height:clamp(380px, calc(100vh - 210px), 760px); }
.om-card {
    position:absolute; inset:0; display:flex; flex-direction:column; background:var(--om-card); overflow:hidden;
    border:2px solid var(--glow-teal); border-radius:22px;
    box-shadow:0 0 0 6px rgba(var(--glow-teal-rgb),.06), 0 26px 60px -30px rgba(var(--glow-teal-rgb),.35);
}
.om-card.is-focus { position:fixed; inset:14px; z-index:1; border-radius:20px; animation:omPop .35s var(--ease); }
@keyframes omPop { from { opacity:0; transform:scale(.97); } to { opacity:1; transform:none; } }
@keyframes omPulse { 0%,100% { box-shadow:0 10px 30px -8px rgba(var(--glow-teal-rgb),.6), 0 0 0 0 rgba(var(--glow-teal-rgb),.35); } 50% { box-shadow:0 10px 30px -8px rgba(var(--glow-teal-rgb),.6), 0 0 0 14px rgba(var(--glow-teal-rgb),0); } }

.om-dim {
    position:fixed; inset:0; z-index:899; background:rgba(32,10,8,.78);
    backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px);
    opacity:0; visibility:hidden; transition:opacity .3s var(--ease), visibility .3s;
}
body.map-focus .om-dim { opacity:1; visibility:visible; }

.om-toolbar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:12px 14px; border-bottom:1px solid var(--line); background:var(--om-card); flex-shrink:0; }
.om-toolbar-spacer { flex:1; }
.om-filters { display:flex; gap:8px; flex-wrap:wrap; }
.om-filter {
    --c:#e74c3c; display:inline-flex; align-items:center; gap:7px; padding:8px 14px; border-radius:999px;
    border:1.5px solid var(--c); background:var(--c); color:#fff; font-family:sans-serif;
    font-weight:600; font-size:.8rem; cursor:pointer; transition:opacity var(--dur-fast) var(--ease), background var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease);
}
.om-filter b { background:rgba(255,255,255,.28); border-radius:999px; padding:1px 8px; font-size:.7rem; font-family:monospace; }
.om-filter:not(.on) { background:var(--om-card); color:var(--c); opacity:.55; }
.om-filter:not(.on) b { background:rgba(0,0,0,.07); }
.om-filter:active { transform:scale(.95); }
.om-exit {
    display:none; align-items:center; gap:7px; padding:8px 16px; border-radius:999px; border:1.5px solid var(--glow-teal);
    background:var(--om-card); color:var(--glow-teal-dim); font-family:sans-serif; font-weight:700; font-size:.8rem; cursor:pointer;
}
.om-exit:hover { background:var(--glow-teal); color:#fff; }
.om-card.is-focus .om-exit { display:inline-flex; }

.om-brgy { position:relative; }
.om-brgy-btn {
    display:flex; align-items:center; gap:8px; background:var(--om-card); border:1.5px solid var(--line); border-radius:999px;
    padding:8px 14px; font-size:.8rem; font-weight:600; cursor:pointer; min-width:170px; color:var(--foam);
    font-family:sans-serif; transition:border-color var(--dur-fast) var(--ease), color var(--dur-fast) var(--ease);
}
.om-brgy-btn:hover { border-color:var(--glow-teal); color:var(--glow-teal); }
.om-brgy-btn .bi-pin-map-fill { color:var(--glow-teal); }
.om-brgy-btn .bi-chevron-down { margin-left:auto; font-size:.65rem; }
.om-brgy-menu {
    position:absolute; top:calc(100% + 6px); left:0; z-index:60; background:var(--om-card); border:1px solid var(--line);
    border-radius:14px; box-shadow:0 14px 36px -10px rgba(120,30,25,.3); min-width:220px; padding:6px;
    display:none; max-height:300px; overflow-y:auto;
}
.om-brgy-menu.show { display:block; }
.om-brgy-menu hr { border:0; border-top:1px solid var(--line); margin:4px 0; }
.om-brgy-opt { padding:8px 10px; border-radius:8px; font-size:.8rem; cursor:pointer; display:flex; align-items:center; gap:8px; color:var(--foam); }
.om-brgy-opt:hover { background:var(--depth); }
.om-brgy-opt.active { background:rgba(var(--glow-teal-rgb),.1); color:var(--glow-teal); font-weight:600; }
.om-brgy-opt .dot { width:8px; height:8px; border-radius:50%; background:var(--glow-teal); flex-shrink:0; opacity:0; }
.om-brgy-opt.active .dot { opacity:1; }

.om-body { position:relative; flex:1; min-height:0; background:#f4ece9; }
#omMap { position:absolute; inset:0; }
.om-placeholder {
    position:absolute; inset:0; display:none; flex-direction:column; align-items:center; justify-content:center; gap:6px;
    text-align:center; padding:0 24px; color:var(--mist); background:linear-gradient(135deg,#f6efea,#eadfd8); z-index:5;
}
.om-placeholder i { font-size:3.4rem; color:var(--glow-teal); opacity:.5; }

.om-activate {
    position:absolute; inset:0; z-index:30; width:100%; border:0; padding:0 0 9% 0; cursor:pointer;
    display:flex; align-items:flex-end; justify-content:center;
    background:linear-gradient(to top, rgba(255,255,255,.6), rgba(255,255,255,0) 55%);
}
.om-activate-pill {
    display:inline-flex; align-items:center; gap:10px; background:var(--glow-teal); color:#fff; padding:15px 30px;
    border-radius:999px; font-family:sans-serif; font-weight:700; font-size:.95rem;
    animation:omPulse 2.2s ease-in-out infinite; transition:transform var(--dur-base) var(--ease);
}
.om-activate:hover .om-activate-pill { transform:translateY(-3px) scale(1.03); }
.om-card.is-focus .om-activate { display:none; }

.om-ctrl {
    position:absolute; bottom:26px; left:50%; transform:translateX(-50%); z-index:20; display:flex; background:var(--om-card);
    border:1.5px solid rgba(0,0,0,.2); border-radius:12px; box-shadow:0 3px 14px rgba(0,0,0,.22); overflow:hidden;
}
.om-ctrl button { width:42px; height:42px; border:0; background:var(--om-card); color:#1a1a1a; font-size:1.05rem; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:background .15s, color .15s; }
.om-ctrl button.active { background:var(--glow-teal); color:#fff; }
.om-ctrl button:hover { background:var(--depth); color:var(--glow-teal); }
.om-ctrl i.sep { display:block; width:1px; height:24px; align-self:center; background:rgba(0,0,0,.1); }

.om-tab {
    position:absolute; top:50%; transform:translateY(-50%); z-index:25; width:22px; height:56px; border:1px solid var(--line);
    background:var(--om-card); display:flex; align-items:center; justify-content:center; cursor:pointer; color:var(--mist); font-size:.7rem;
    box-shadow:0 2px 8px rgba(0,0,0,.1); transition:left .3s var(--ease), right .3s var(--ease), background .15s;
}
.om-tab:hover { background:var(--depth); color:var(--glow-teal); }
.om-tab-left { left:0; border-left:0; border-radius:0 10px 10px 0; }
.om-tab-left.open { left:290px; }
.om-tab-left.open i { transform:rotate(180deg); }

.om-list {
    position:absolute; left:0; top:0; bottom:0; width:290px; z-index:22; background:var(--om-card); border-right:1px solid var(--line);
    display:flex; flex-direction:column; transform:translateX(-100%); transition:transform .3s var(--ease); box-shadow:6px 0 24px -12px rgba(0,0,0,.25);
}
.om-list.open { transform:none; }
.om-list-search { padding:12px; flex-shrink:0; }
.om-list-search input { width:100%; border:1.5px solid var(--line); border-radius:999px; padding:9px 14px; font-size:.82rem; outline:none; font-family:sans-serif; color:var(--foam); background:var(--om-card); }
.om-list-search input:focus { border-color:var(--glow-teal); }
.om-list-scroll { flex:1; overflow-y:auto; padding-bottom:12px; }
.om-sec-label { font-size:.62rem; font-weight:700; text-transform:uppercase; letter-spacing:.08em; color:var(--mist); padding:10px 14px 5px; display:flex; align-items:center; gap:6px; font-family:monospace; }
.om-sec-label .dot { width:8px; height:8px; border-radius:50%; flex-shrink:0; }
.om-sec-label .cnt { margin-left:auto; background:var(--depth); color:var(--glow-teal-dim); border-radius:999px; padding:1px 8px; }
.om-pin { cursor:pointer; padding:8px 10px; display:flex; align-items:center; gap:10px; margin:2px 8px; border-radius:10px; transition:background .15s, transform .15s; }
.om-pin:hover { background:var(--depth); transform:translateX(2px); }
.om-pin .ico { width:38px; height:38px; border-radius:9px; display:flex; align-items:center; justify-content:center; font-size:.95rem; flex-shrink:0; }
.om-pin .thumb { width:38px; height:38px; border-radius:9px; background-size:cover; background-position:center; background-color:var(--depth); flex-shrink:0; border:1px solid var(--line); }
.om-pin .info { flex:1; min-width:0; }
.om-pin .nm { font-size:.8rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; color:var(--foam); }
.om-pin .sb { font-size:.7rem; color:var(--mist); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.om-empty { text-align:center; color:var(--mist); padding:14px; font-size:.78rem; }

.om-details {
    position:absolute; right:0; top:0; bottom:0; width:300px; z-index:22; background:var(--om-card); border-left:1px solid var(--line);
    transform:translateX(100%); transition:transform .3s var(--ease); box-shadow:-6px 0 24px -12px rgba(0,0,0,.25); overflow-y:auto;
}
.om-details.open { transform:none; }
.om-details-inner { padding:14px; }
.om-d-top { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
.om-badge { font-size:.62rem; padding:4px 11px; border-radius:999px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; font-family:monospace; }
.om-d-close { width:30px; height:30px; border-radius:50%; border:1.5px solid var(--line); background:var(--om-card); color:var(--mist); cursor:pointer; display:flex; align-items:center; justify-content:center; }
.om-d-close:hover { border-color:var(--glow-teal); color:var(--glow-teal); }
.om-d-img { width:100%; height:130px; object-fit:cover; border-radius:12px; margin-bottom:10px; display:none; }
.om-d-name { font-family:sans-serif; font-weight:700; font-size:1rem; color:var(--foam); margin-bottom:6px; }
.om-d-desc { font-size:.78rem; line-height:1.5; color:var(--mist); margin-bottom:10px; }
.om-d-meta .row { font-size:.78rem; color:var(--foam); margin-bottom:6px; display:flex; align-items:flex-start; gap:8px; }
.om-d-meta .row i { color:var(--glow-teal); margin-top:2px; }
.om-d-hr { border:0; border-top:1px solid var(--line); margin:12px 0; }
.om-d-dirtitle { font-size:.75rem; font-weight:700; color:var(--foam); margin-bottom:8px; display:flex; align-items:center; gap:6px; }
.om-d-dirtitle i { color:var(--glow-teal); }
.om-modes, .om-srcs { display:flex; gap:6px; margin-bottom:8px; }
.om-modes button, .om-srcs button {
    flex:1; display:flex; flex-direction:column; align-items:center; gap:4px; padding:9px 2px; border-radius:12px;
    border:1.5px solid var(--line); background:var(--om-card); color:var(--mist); font-size:.65rem; font-weight:600; cursor:pointer;
    font-family:sans-serif; transition:border-color .15s, color .15s, background .15s;
}
.om-modes button i, .om-srcs button i { font-size:1.1rem; }
.om-modes button:hover, .om-srcs button:hover { border-color:var(--glow-teal); color:var(--glow-teal); background:rgba(var(--glow-teal-rgb),.05); }
.om-d-note { font-size:.68rem; color:var(--mist); text-align:center; margin-top:4px; }

.map-marker-wrap {
    width:44px; height:44px; border-radius:50%; border:3px solid #fff; box-shadow:0 2px 8px rgba(0,0,0,.3); cursor:pointer;
    overflow:hidden; display:flex; align-items:center; justify-content:center; flex-shrink:0; transition:transform .15s;
}
.map-marker-wrap:hover { transform:scale(1.12); }
.map-marker-wrap img { width:100%; height:100%; object-fit:cover; display:block; }
.map-marker-wrap .marker-icon { color:#fff; font-size:16px; }

/* "Directions are in the app" popup */
.app-prompt {
    position:fixed; inset:0; z-index:1200; display:none; align-items:center; justify-content:center; padding:6vw;
    background:rgba(32,10,8,.7); backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px);
}
.app-prompt.show { display:flex; }
.app-prompt-card {
    background:var(--om-card); border-radius:22px; max-width:420px; width:100%; padding:34px 30px 28px; text-align:center;
    border-top:5px solid var(--glow-teal); box-shadow:0 30px 80px -20px rgba(0,0,0,.5); animation:omPop .3s var(--ease);
}
.app-prompt-icon { width:60px; height:60px; border-radius:18px; margin:0 auto 16px; background:rgba(var(--glow-teal-rgb),.1); color:var(--glow-teal); font-size:1.7rem; display:flex; align-items:center; justify-content:center; }
.app-prompt-card h3 { font-size:1.35rem; color:var(--foam); margin-bottom:8px; }
.app-prompt-card p { font-size:.9rem; line-height:1.6; color:var(--mist); margin-bottom:22px; }
.app-prompt-actions { display:flex; flex-direction:column; gap:10px; }
.app-prompt-actions .btn-primary, .app-prompt-actions .btn-ghost { justify-content:center; cursor:pointer; border:none; }
.app-prompt-actions .btn-ghost { border:1.5px solid rgba(var(--glow-teal-rgb),.35); background:transparent; }

@media (max-width:900px) {
    .map-section { padding:72px 5vw 24px; }
}
@media (max-width:700px) {
    .om-slot { height:calc(100vh - 190px); min-height:420px; }
    .om-card.is-focus { inset:0; border-radius:0; }
    .om-list { width:86%; }
    .om-tab-left.open { left:calc(86% ); }
    .om-details { width:92%; }
    .om-toolbar { gap:8px; padding:10px; }
    .om-brgy { order:1; }
    .om-toolbar-spacer { order:2; }
    .om-exit { order:3; padding:7px 13px; }
    .om-filters { order:4; flex:1 1 100%; flex-wrap:nowrap; }
    .om-brgy-btn { min-width:0; padding:7px 12px; }
    .om-filter { flex:1; justify-content:center; padding:7px 6px; font-size:.72rem; gap:5px; }
    .om-filter b { padding:1px 6px; }
}

.app-prompt .btn-primary { color:#fff; }
.app-prompt .btn-ghost { color:var(--glow-teal-dim); }

/* Every section's photo/video used to leave a 60px "peek" strip at the bottom (it showed the dark
   next section). Here the next thing is the map band, so fill the full height instead. */
@media (min-width:901px) { .hero-sticky-media { height:100vh; } }

/* compact footer */
.footer { padding:14px 5vw 12px; }
.footer-row { margin-bottom:8px; gap:12px; }
/* no coloured/dark gradient over the spot cards — text sits straight on the photo */
.spot-overlay { background:none !important; }
.spot-name, .spot-meta { text-shadow:0 1px 3px rgba(0,0,0,.9), 0 2px 14px rgba(0,0,0,.7); }
.spot-name { color:#fff; }
.spot-meta { color:#ffd0c9; }

/* terrain cards: see-through glass */
.stack-panel[style*="transparent"] .terrain-card { background:rgba(20,8,6,.18); backdrop-filter:blur(5px); -webkit-backdrop-filter:blur(5px); border-color:rgba(255,255,255,.3); }
.stack-panel[style*="transparent"] .terrain-card p, .stack-panel[style*="transparent"] .terrain-card h4 { text-shadow:0 1px 8px rgba(0,0,0,.6); }
/* download card: photo fully visible, text itself is highlighted (white, bold, strong shadow) */
.app-band:has(.app-band-card-bg) { --foam:#ffffff; --mist:#ffffff; --glow-coral:#ffc2b9; --glow-teal:#ff7a6c; }
.app-band .app-copy { background:none; }
.app-band .app-qr-side { background:none; border-left:0; }
.app-band .app-copy h2 { color:#fff; font-weight:800; text-shadow:0 2px 4px rgba(0,0,0,.85), 0 4px 22px rgba(0,0,0,.75); }
.app-band .app-copy p { color:#fff; font-weight:500; text-shadow:0 1px 3px rgba(0,0,0,.9), 0 2px 16px rgba(0,0,0,.8); }
.app-band .app-feature { color:#fff; font-weight:600; text-shadow:0 1px 3px rgba(0,0,0,.9), 0 2px 14px rgba(0,0,0,.75); }
.app-band .app-feature i { color:#ff8a7e; filter:drop-shadow(0 1px 3px rgba(0,0,0,.8)); }
.app-band .section-eyebrow { color:#ffc2b9; font-weight:700; text-shadow:0 1px 3px rgba(0,0,0,.9), 0 2px 12px rgba(0,0,0,.7); }
.app-band .section-eyebrow::before { background:#ffc2b9; box-shadow:0 1px 3px rgba(0,0,0,.7); }
.app-band .app-qr-side > :not(.app-qr-box):not(a) { color:#fff; font-weight:700; text-shadow:0 1px 3px rgba(0,0,0,.9), 0 2px 12px rgba(0,0,0,.75); }

/* slimmer header */
.nav { padding:10px 5vw; }
.nav.scrolled { padding:6px 5vw; background:rgba(242,234,228,.94); }
.nav-brand { gap:12px; }
.nav-brand-logo { height:92px; width:auto; max-width:120px; object-fit:contain; transition:height .35s var(--ease); filter:drop-shadow(0 3px 8px rgba(0,0,0,.3)); }
.nav.scrolled .nav-brand-logo { height:50px; }
/* the brand name pops in word by word, then wiggles now and then */
.brand-text { display:inline-flex; gap:.28em; font-weight:800; font-size:1.2rem; }
.brand-text .w { display:inline-block; animation:wordPop .7s cubic-bezier(.34,1.56,.64,1) both, wordWiggle 7s ease-in-out 2.5s infinite; }
.brand-text .w:nth-child(1) { animation-delay:.35s, 2.5s; } .brand-text .w:nth-child(2) { animation-delay:.6s, 2.7s; }
.brand-text .w:last-child { color:#ff6a5c; }
.nav.scrolled .brand-text { color:var(--foam); } .nav.scrolled .brand-text .w:last-child { color:#d6453d; }
@keyframes wordPop { from { transform:translateY(28px) scale(.4); opacity:0; } to { transform:none; opacity:1; } }
@keyframes wordWiggle { 0%,86%,100% { transform:none; } 90% { transform:translateY(-5px) rotate(-3deg); } 94% { transform:translateY(0) rotate(2deg); } }
@media (prefers-reduced-motion:reduce) { .brand-text .w { animation:none; } }
.nav-brand { font-size:.98rem; }
.nav-music-btn, .nav-menu-btn, .nav-right > button { width:34px; height:34px; border-radius:10px; font-size:1rem; }

/* ── "View full details" button + details modal + photo viewer ── */
.om-d-more { width:100%; margin-top:6px; display:flex; align-items:center; justify-content:center; gap:8px; padding:10px 12px; border-radius:12px; border:1.5px solid var(--glow-teal); background:rgba(var(--glow-teal-rgb),.07); color:var(--glow-teal-dim); font-weight:700; font-size:.8rem; cursor:pointer; font-family:sans-serif; transition:background .15s, color .15s; }
.om-d-more:hover { background:var(--glow-teal); color:#fff; }
.om-modal { position:fixed; inset:0; z-index:1100; display:none; align-items:center; justify-content:center; padding:3vh 3vw; background:rgba(20,8,6,.62); }
.om-modal.show { display:flex; }
.om-modal-card { position:relative; display:grid; grid-template-columns:1.2fr 1fr; width:100%; max-width:1040px; max-height:92vh; background:var(--om-card); border-radius:22px; overflow:hidden; box-shadow:0 30px 90px -20px rgba(0,0,0,.6); animation:omPop .3s var(--ease); }
.om-modal-close { position:absolute; top:12px; right:12px; z-index:6; width:36px; height:36px; border-radius:50%; border:0; background:rgba(255,255,255,.92); color:#2a1512; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,.25); display:flex; align-items:center; justify-content:center; }
.om-modal-close:hover { background:var(--glow-teal); color:#fff; }
.om-m-gal { background:#1a0d0a; display:flex; flex-direction:column; min-height:0; }
.om-m-stage { position:relative; flex:1; min-height:300px; overflow:hidden; touch-action:pan-y; cursor:zoom-in; user-select:none; }
.om-m-track { display:flex; height:100%; transition:transform .38s var(--ease); }
.om-m-track > div { flex:0 0 100%; height:100%; background-size:cover; background-position:center; }
.om-m-track > div.empty { display:flex; align-items:center; justify-content:center; color:#fff; opacity:.5; font-size:3rem; background:linear-gradient(135deg,#3a1d17,#1a0d0a); }
.om-m-arrow { position:absolute; top:50%; transform:translateY(-50%); z-index:4; width:40px; height:40px; border-radius:50%; border:0; background:rgba(255,255,255,.9); color:#2a1512; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,.3); display:flex; align-items:center; justify-content:center; }
.om-m-arrow:hover { background:var(--glow-teal); color:#fff; }
.om-m-arrow.prev { left:12px; } .om-m-arrow.next { right:12px; }
.om-m-count { position:absolute; left:12px; bottom:12px; z-index:4; padding:4px 11px; border-radius:999px; background:rgba(0,0,0,.55); color:#fff; font-size:.72rem; font-family:monospace; }
.om-m-hint { position:absolute; right:12px; bottom:12px; z-index:4; padding:4px 11px; border-radius:999px; background:rgba(0,0,0,.55); color:#fff; font-size:.7rem; display:flex; align-items:center; gap:6px; }
.om-m-thumbs { display:flex; gap:8px; padding:10px; overflow-x:auto; background:#120806; scrollbar-width:thin; }
.om-m-thumbs:empty { display:none; }
.om-m-thumbs button { flex:0 0 64px; height:48px; border-radius:8px; border:2px solid transparent; background-size:cover; background-position:center; cursor:pointer; opacity:.6; padding:0; }
.om-m-thumbs button.on { border-color:var(--glow-teal); opacity:1; }
.om-m-info { padding:28px 28px 24px; overflow-y:auto; display:flex; flex-direction:column; gap:12px; min-height:0; }
.om-m-name { font-family:sans-serif; font-size:1.5rem; font-weight:700; color:var(--foam); margin:2px 0 0; padding-right:28px; }
.om-m-meta { display:flex; flex-direction:column; gap:8px; }
.om-m-meta .row { display:flex; align-items:flex-start; gap:10px; font-size:.86rem; color:var(--foam); }
.om-m-meta .row i { color:var(--glow-teal); margin-top:2px; }
.om-m-meta a { color:inherit; text-decoration:underline; text-decoration-color:rgba(var(--glow-teal-rgb),.4); }
.om-m-desc { font-size:.9rem; line-height:1.7; color:var(--mist); white-space:pre-line; margin:0; }
.om-m-actions { margin-top:auto; padding-top:10px; display:flex; flex-direction:column; gap:8px; }
.om-m-actions .btn-primary { justify-content:center; cursor:pointer; border:none; }
.om-lightbox { position:fixed; inset:0; z-index:1150; display:none; align-items:center; justify-content:center; background:rgba(0,0,0,.94); }
.om-lightbox.show { display:flex; }
.om-lightbox img { max-width:92vw; max-height:88vh; object-fit:contain; border-radius:8px; box-shadow:0 20px 80px rgba(0,0,0,.7); }
.om-lb-close, .om-lb-arrow { position:absolute; width:44px; height:44px; border-radius:50%; border:0; background:rgba(255,255,255,.14); color:#fff; font-size:1.1rem; cursor:pointer; display:flex; align-items:center; justify-content:center; }
.om-lb-close:hover, .om-lb-arrow:hover { background:var(--glow-teal); }
.om-lb-close { top:16px; right:16px; }
.om-lb-arrow { top:50%; transform:translateY(-50%); } .om-lb-arrow.prev { left:16px; } .om-lb-arrow.next { right:16px; }
.om-lb-count { position:absolute; bottom:16px; left:50%; transform:translateX(-50%); color:#fff; font-size:.78rem; font-family:monospace; background:rgba(255,255,255,.14); padding:4px 12px; border-radius:999px; }
.om-single .om-m-arrow, .om-single .om-m-count { display:none; }
@media (max-width:820px) {
    .om-modal { padding:0; }
    .om-modal-card { grid-template-columns:1fr; grid-template-rows:42vh minmax(0,1fr); max-height:100vh; height:100%; border-radius:0; }
    .om-m-stage { min-height:0; }
    .om-m-info { padding:20px 18px; }
}
.om-m-info .om-d-badge { align-self:flex-start; }

/* ═══ FONTS — titles: Barabara (put Barabara.woff2 / .otf / .ttf in public/fonts/; Montserrat shows until then). Subtext: Montserrat. ═══ */
@font-face { font-family:'OpolTitle'; src:url("{{ asset('fonts/Barabara.woff2') }}") format('woff2'), url("{{ asset('fonts/Barabara.otf') }}") format('opentype'), url("{{ asset('fonts/Barabara.ttf') }}") format('truetype'); font-display:swap; font-weight:100 900; }
:root { --font-title:'OpolTitle','Montserrat',sans-serif; --font-hl:'OpolTitle','Montserrat',sans-serif; --font-text:'Montserrat',sans-serif; }
body { font-family:var(--font-text); }
h1,h2,h3,h4,.nav-brand,.footer-brand,.om-d-name,.om-m-name,.spot-name,.stat-val { font-family:var(--font-title); }
.hero-sub,.section-lede,.section p,.app-copy p,.terrain-card p,.footer-links a,.btn-primary,.btn-ghost,.dropdown-item { font-family:var(--font-text); }

/* ═══ INTERACTIVE LAYER ═══ */
#fxProgress { position:fixed; top:0; left:0; height:3px; width:100%; z-index:300; transform-origin:0 50%; transform:scaleX(0); background:linear-gradient(90deg,#ff8a7e,#d6453d); pointer-events:none; }
body.map-focus #fxProgress { opacity:0; }
.fx-top { position:fixed; right:18px; bottom:20px; z-index:90; width:42px; height:42px; border-radius:50%; border:0; background:#d6453d; color:#fff; font-size:1.05rem; cursor:pointer; box-shadow:0 8px 22px -6px rgba(214,69,61,.6); display:flex; align-items:center; justify-content:center; opacity:0; transform:translateY(14px); pointer-events:none; transition:opacity .3s, transform .3s; }
.fx-top.show { opacity:1; transform:none; pointer-events:auto; }
.fx-top:hover { background:#b3322b; }
body.map-focus .fx-top, html.map-locked .fx-top { display:none; }
/* hero entrance */
@keyframes fxRise { from { opacity:0; transform:translateY(26px); } to { opacity:1; transform:none; } }
.hero-eyebrow, .hero h1, .hero-sub, .hero-actions, .stats { animation:fxRise .8s var(--ease) both; }
.hero h1 { animation-delay:.12s; } .hero-sub { animation-delay:.24s; } .hero-actions { animation-delay:.36s; } .stats { animation-delay:.5s; }
/* cursor spotlight on cards */
.terrain-card, .spot-card { position:relative; overflow:hidden; }
.terrain-card::after, .spot-card::after { content:''; position:absolute; inset:0; pointer-events:none; opacity:0; transition:opacity .25s;
    background:radial-gradient(260px circle at var(--mx,50%) var(--my,50%), rgba(255,255,255,.28), transparent 60%); }
.terrain-card:hover::after, .spot-card:hover::after { opacity:1; }
.spot-card { transition:transform .35s var(--ease), box-shadow .35s var(--ease); }
.spot-card:hover { box-shadow:0 22px 50px -20px rgba(0,0,0,.55); }
/* terrain cards expand on hover (desktop) */
@media (min-width:901px) and (hover:hover) {
    .terrain-grid { display:flex; gap:16px; }
    .terrain-card { flex:1 1 0; transition:flex .55s var(--ease), border-color .3s, transform .3s; }
    .terrain-grid:hover .terrain-card { flex:.8 1 0; }
    .terrain-grid .terrain-card:hover { flex:1.5 1 0; }
}
/* magnetic buttons use the independent `translate` property so they never fight other transforms */
.btn-primary, .btn-ghost { translate:var(--tx,0) var(--ty,0); transition:translate .2s var(--ease), box-shadow .25s, background .2s, color .2s, border-color .2s; }
/* parallax photo layers */
.hero-panel-photo-bg, .section-panel-photo-bg { transform:translate3d(0,var(--py,0px),0) scale(1.12); will-change:transform; }
@media (max-width:900px) { .hero-panel-photo-bg, .section-panel-photo-bg { transform:scale(1.02); } }
@media (prefers-reduced-motion:reduce) { .hero-eyebrow,.hero h1,.hero-sub,.hero-actions,.stats { animation:none; } .hero-panel-photo-bg,.section-panel-photo-bg { transform:scale(1.02); } }

/* ═══ HERO — big left-aligned title with one highlighted word, rounded CTA (inspired by seepangasinan.com) ═══ */
.hero { align-items:flex-start; text-align:left; padding-left:clamp(24px,9vw,150px); padding-right:6vw; }
.hero h1 { font-size:clamp(2.3rem,5.6vw,4.9rem); font-weight:800; line-height:1; letter-spacing:-.02em; max-width:15ch; margin-bottom:18px; }
.hero h1 .hl, .hero h1 em { color:#ff3b4e; font-style:normal; }
.hero-sub { font-size:clamp(1rem,1.5vw,1.2rem); font-weight:500; max-width:46ch; margin-bottom:28px; }
.hero-actions { justify-content:flex-start; gap:14px; }
.hero-actions .btn-primary { padding:16px 34px; border-radius:16px; font-size:1rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; box-shadow:0 14px 34px -12px rgba(214,69,61,.7); }
.hero-actions .btn-ghost { padding:15px 26px; border-radius:16px; font-weight:700; }
.stats { justify-content:flex-start; }
@media (max-width:900px) { .hero { padding-left:6vw; } .hero h1 { max-width:none; } }

/* section links in the header (desktop) */
.nav-links { display:flex; align-items:center; gap:clamp(14px,2.2vw,34px); margin-left:auto; margin-right:clamp(12px,2vw,28px); }
.nav-links a { position:relative; padding:6px 0; font-family:var(--font-text); font-weight:600; font-size:.86rem; color:var(--foam); white-space:nowrap; text-shadow:0 1px 8px rgba(0,0,0,.25); transition:color .2s; }
.nav-links a::after { content:''; position:absolute; left:0; right:0; bottom:0; height:2px; border-radius:2px; background:#d6453d; transform:scaleX(0); transform-origin:left; transition:transform .3s var(--ease); }
.nav-links a:hover, .nav-links a.on { color:var(--glow-teal); }
.nav-links a:hover::after, .nav-links a.on::after { transform:scaleX(1); }
.nav:not(.scrolled) .nav-links a { text-shadow:0 1px 8px rgba(0,0,0,.35); }
@media (max-width:1000px) { .nav-links { display:none; } }
body.map-focus .nav-links { pointer-events:none; }

.nav-links a { display:inline-flex; align-items:center; gap:7px; }
.nav-links a i { color:#ff6a5c; font-size:1rem; transition:transform .25s var(--ease); }
.nav.scrolled .nav-links a i { color:#d6453d; }
.nav-links a:hover i, .nav-links a.on i { transform:translateY(-2px) scale(1.12); }
/* on desktop the section links live in the header; the menu keeps only Staff Portal. On small screens (no header links) the full menu stays. */
@media (min-width:1001px) {
    #navDropdown .dropdown-item:not(.dropdown-item-muted), #navDropdown .dropdown-divider { display:none; }
}

/* keep the hero text clear of the taller header/logo */
.hero { padding-top:clamp(140px,19vh,190px); }
@media (max-width:900px) { .hero { padding-top:130px; } }

/* titles + highlighted words = Barabara (Outfit until the font file is added); body/subtext = Montserrat */
h1,h2,h3 { font-weight:800; letter-spacing:-.015em; }
.hl, .hero h1 .hl, .hero h1 em, h2 .hl { font-family:var(--font-hl) !important; font-weight:800; }
h2 .hl { color:#d6453d; font-style:normal; }
.section-eyebrow, .hero-eyebrow { font-family:var(--font-hl) !important; font-weight:600; letter-spacing:.02em; text-transform:none; font-size:1.05rem; }

/* ═══ BARANGAY MAP ═══ */
.bm-section { position:relative; z-index:2; background:#f2eae4; padding:84px 5vw 64px; }
.bm-wrap { max-width:1180px; margin:0 auto; display:grid; grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr); gap:clamp(24px,4vw,56px); align-items:center; }
.bm-section { --foam:#2a1512; --mist:#6b5a56; --line:rgba(120,40,35,.14); --glow-teal:#d6453d; --glow-teal-rgb:214,69,61; --glow-coral:#c73e2f; }
.bm-text h2 { font-size:clamp(1.8rem,3.6vw,2.8rem); font-weight:800; color:var(--foam); margin-bottom:12px; max-width:14ch; }
.bm-text .section-lede { color:var(--mist); margin-bottom:20px; max-width:44ch; }
.bm-chips { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:20px; }
.bm-chips button { padding:7px 14px; border-radius:999px; border:1.5px solid var(--line); background:#fbf8f5; color:var(--foam); font-family:var(--font-text); font-weight:600; font-size:.78rem; cursor:pointer; transition:all .18s; }
.bm-chips button:hover, .bm-chips button.on { background:#e8684f; border-color:#e8684f; color:#fff; }
.bm-card { min-height:132px; border-radius:18px; background:#fbf8f5; border:1.5px solid var(--line); padding:20px 22px; display:flex; align-items:center; box-shadow:0 18px 40px -26px rgba(120,40,35,.35); }
.bm-card-empty { color:var(--mist); font-size:.9rem; display:flex; align-items:center; gap:10px; } .bm-card-empty i { color:#d6453d; }
.bm-card-body { width:100%; } .bm-card-body[hidden], .bm-tag[hidden] { display:none; }
.bm-card-name { font-family:var(--font-title); font-size:1.5rem; font-weight:800; color:var(--foam); margin-bottom:10px; }
.bm-counts { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
.bm-counts span { display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:999px; font-size:.78rem; font-weight:700; background:#f0e6e1; color:var(--foam); }
.bm-counts i { font-size:.85rem; }
.bm-go { border:none; cursor:pointer; padding:11px 22px; border-radius:14px; font-size:.85rem; }
.bm-go[hidden] { display:none; }
.bm-mapcard { position:relative; border-radius:26px; overflow:hidden; background:#8f2a24; box-shadow:0 30px 70px -30px rgba(120,30,25,.65); border:2px solid #fff; }
.bm-mapcard svg { display:block; width:100%; height:auto; max-height:78vh; }
.bm-sea { fill:rgba(255,235,225,.35); font-family:var(--font-title); font-style:italic; font-size:34px; letter-spacing:.06em; pointer-events:none; }
.bm-p { fill:#f7ede7; stroke:#8f2a24; stroke-width:1.6; stroke-linejoin:round; cursor:pointer; transition:fill .18s; }
.bm-p:hover, .bm-p.hot { fill:#e8684f; }
.bm-p.sel { fill:#e8684f; stroke:#4f1612; stroke-width:2.4; }
.bm-tag { position:absolute; z-index:4; transform:translate(14px,-50%); padding:7px 16px; background:#e8294d; color:#fff; font-family:var(--font-text); font-weight:700; font-size:.82rem; border-radius:3px; pointer-events:none; white-space:nowrap; box-shadow:0 6px 16px rgba(0,0,0,.3); }
.bm-tag::before { content:''; position:absolute; left:-9px; top:50%; transform:translateY(-50%); border:9px solid transparent; border-left:0; border-right-color:#e8294d; }
@media (max-width:900px) { .bm-wrap { grid-template-columns:1fr; } .bm-mapcard { order:-1; } .bm-text h2 { max-width:none; } .bm-section { padding:76px 5vw 44px; } }

/* barangay map: full-bleed like the sample — the map IS the section, text + card float over it */
@media (min-width:901px) {
    .bm-section { height:100vh; height:100svh; min-height:600px; padding:0; display:block; overflow:hidden; background:#8f2a24; }
    .bm-wrap { position:static; display:block; max-width:none; margin:0; }
    .bm-mapcard { position:absolute; inset:clamp(205px,31vh,300px) 0 14px 0; border:0; border-radius:0; box-shadow:none; background:transparent; z-index:1; }
    .bm-mapcard svg { width:100%; height:100%; max-height:none; }
    .bm-text { position:absolute; left:4vw; top:clamp(92px,13vh,120px); width:min(700px,60vw); z-index:3; }
    .bm-text h2 { color:#fff; max-width:none; font-size:clamp(2rem,3.8vw,3.1rem); text-shadow:0 2px 14px rgba(40,8,6,.45); }
    .bm-text h2 .hl { color:#ffc9a8; }
    .bm-text .section-eyebrow { color:#ffcfb5; }
    .bm-text .section-lede { color:rgba(255,255,255,.88); max-width:58ch; }
    .bm-chips button { background:rgba(255,255,255,.14); border-color:rgba(255,255,255,.38); color:#fff; backdrop-filter:blur(4px); }
    .bm-chips button:hover, .bm-chips button.on { background:#e8684f; border-color:#e8684f; color:#fff; }
    .bm-section > .bm-card { position:absolute; right:4vw; bottom:6vh; width:min(400px,38vw); z-index:3; }
}
@media (max-width:900px) { .bm-section { min-height:0; display:block; padding:76px 5vw 44px; } .bm-mapcard svg { max-height:none; } .bm-section > .bm-card { margin-top:18px; } }

/* popup shown when a barangay is picked on the map */
.bm-pop { position:fixed; inset:0; z-index:1000; display:flex; align-items:center; justify-content:center; padding:16px; background:rgba(40,8,6,.5); }
.bm-pop[hidden] { display:none; }
.bm-pop-card { position:relative; width:min(430px,100%); max-height:92vh; overflow:auto; border-radius:22px; background:#fbf8f5; box-shadow:0 30px 80px -20px rgba(0,0,0,.6); animation:omPop .3s var(--ease); }
.bm-pop-x { position:absolute; top:12px; right:12px; z-index:3; width:36px; height:36px; border-radius:50%; border:0; cursor:pointer; background:rgba(255,255,255,.92); color:#2a1512; box-shadow:0 2px 10px rgba(0,0,0,.25); display:flex; align-items:center; justify-content:center; }
.bm-pop-x:hover { background:#d6453d; color:#fff; }
.bm-pop-img { height:200px; background:linear-gradient(155deg,#e8684f,#8f2a24) center/cover no-repeat; display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,.7); font-size:2.6rem; }
.bm-pop-img.has { font-size:0; }
.bm-pop-body { padding:20px 24px 24px; display:flex; flex-direction:column; gap:10px; }
.bm-pop-eyebrow { font-family:var(--font-hl); color:#d6453d; font-size:1rem; }
.bm-pop-name { font-family:var(--font-title); font-size:1.9rem; color:#b3322b; margin:0; line-height:1.05; }
.bm-pop-desc { margin:0; font-size:.88rem; line-height:1.65; color:var(--mist); }
.bm-pop-top { font-size:.82rem; color:var(--foam); } .bm-pop-top:empty { display:none; } .bm-pop-top b { color:#b3322b; }
.bm-pop .bm-go { justify-content:center; margin-top:4px; }
.bm-pop .bm-counts { margin-bottom:0; }


/* ═══ BARANGAY PAGE ═══ */
.bp { --om-card:#f8f3ee; --depth:#eae0d9; padding-top:clamp(110px,15vh,150px); min-height:100vh; }
.bp-hero, .bp-mapsec, .bp-seesec, .bp-appcta { max-width:1180px; margin:0 auto; padding:0 5vw; }
.bp-crumb { font-family:var(--font-text); font-weight:700; font-size:.92rem; letter-spacing:.02em; text-transform:uppercase; color:#d6453d; margin-bottom:6px; }
.bp-crumb a { color:inherit; } .bp-crumb a:hover { text-decoration:underline; }
.bp h1 { font-size:clamp(2.6rem,6.4vw,5rem); font-weight:800; line-height:1; letter-spacing:-.02em; color:#b3322b; margin:0 0 18px; }
.bp-desc { max-width:68ch; font-size:1rem; line-height:1.75; color:var(--mist); margin-bottom:18px; }
.bp-counts { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:34px; }
.bp-counts span { display:inline-flex; align-items:center; gap:7px; padding:8px 16px; border-radius:999px; background:#fbf8f5; border:1.5px solid var(--line); font-weight:700; font-size:.84rem; color:var(--foam); }
.bp h2 { font-size:clamp(1.6rem,3vw,2.3rem); font-weight:800; color:#b3322b; margin:0 0 8px; }
.bp-sub { color:var(--mist); margin-bottom:18px; max-width:62ch; }
.bp-mapsec { margin-bottom:56px; scroll-margin-top:90px; }
.bp-slot { height:clamp(480px,74vh,740px); }
.bp-slot .om-card { border-radius:22px; }
.bp-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:6px 0 22px; }
.bp-tab { padding:8px 16px; border-radius:999px; border:1.5px solid var(--line); background:#fbf8f5; color:var(--foam); font-family:var(--font-text); font-weight:700; font-size:.82rem; cursor:pointer; }
.bp-tab b { margin-left:6px; opacity:.6; font-weight:700; }
.bp-tab:hover, .bp-tab.on { background:#d6453d; border-color:#d6453d; color:#fff; }
.bp-cards { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:22px; margin-bottom:60px; }
.bp-card { display:flex; flex-direction:column; gap:10px; padding:0; border:0; background:none; cursor:pointer; text-align:center; font-family:inherit; }
.bp-card-img { position:relative; display:flex; align-items:center; justify-content:center; width:100%; aspect-ratio:1/1; border-radius:20px; overflow:hidden; background:#e6d9d2 center/cover no-repeat; transition:transform .35s var(--ease), box-shadow .35s var(--ease); font-size:2.4rem; color:#b3322b; }
.bp-card:hover .bp-card-img { transform:translateY(-6px); box-shadow:0 22px 40px -20px rgba(120,40,35,.55); }
.bp-card-badge { position:absolute; left:12px; top:12px; padding:4px 11px; border-radius:999px; color:#fff; font-size:.7rem; font-weight:700; font-family:var(--font-text); }
.bp-card-name { font-family:var(--font-title); font-weight:700; font-size:1.02rem; color:#b3322b; line-height:1.25; }
.bp-empty { grid-column:1/-1; padding:30px; text-align:center; color:var(--mist); border:1.5px dashed var(--line); border-radius:18px; }
.bp-appcta { margin-bottom:60px; }
.bp-appcta > div { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; padding:26px 30px; border-radius:22px; background:#fbf8f5; border:1.5px solid var(--line); }
.bp-appcta strong { font-family:var(--font-title); font-size:1.2rem; color:#b3322b; display:block; margin-bottom:4px; } .bp-appcta span { color:var(--mist); font-size:.92rem; }
.bp-appcta a.btn-primary { text-decoration:none; }
@media (max-width:820px) { .bp-slot { height:calc(100vh - 140px); min-height:480px; } .bp-cards { grid-template-columns:repeat(2,1fr); gap:14px; } }

/* full-view map mode */
body.map-focus .bp-mapsec { position:relative; z-index:900; }
body.map-focus .bp-slot .om-card.is-focus { border-radius:20px; }
.bp-slot .om-card:not(.is-focus) .om-exit { display:none; }

/* barangay name as a dropdown in the page title */
.bp h1 { position:relative; }
.bp-h1btn { display:inline-flex; align-items:center; gap:.22em; padding:0; border:0; background:none; color:inherit; font:inherit; letter-spacing:inherit; cursor:pointer; text-align:left; }
.bp-h1btn i { font-size:.4em; margin-top:.35em; padding:.5em .62em; border-radius:50%; background:#fbf8f5; border:1.5px solid var(--line); color:#d6453d; transition:transform .25s var(--ease), background .2s; }
.bp-h1btn:hover i, .bp-h1btn.open i { background:#d6453d; color:#fff; }
.bp-h1btn.open i { transform:rotate(180deg); }
.bp-title-menu { position:absolute; left:0; top:calc(100% + 4px); z-index:60; width:min(560px,92vw); max-height:60vh; overflow:auto; display:none; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:6px; padding:12px; background:#fbf8f5; border:1.5px solid var(--line); border-radius:18px; box-shadow:0 26px 60px -24px rgba(120,40,35,.55); font-size:1rem; letter-spacing:0; }
.bp-title-menu.show { display:grid; }
.bp-title-opt { padding:9px 12px; border:0; border-radius:10px; background:none; text-align:left; font-family:var(--font-text); font-weight:600; font-size:.88rem; color:var(--foam); cursor:pointer; }
.bp-title-opt:hover { background:#f0e1da; } .bp-title-opt.on { background:#d6453d; color:#fff; }

.bp-title-opt i { margin-right:6px; }
.bp-title-opt[data-id=""] { grid-column:1/-1; border-bottom:1px solid var(--line); border-radius:10px 10px 0 0; margin-bottom:4px; }

/* ratings + reviews inside the details modal */
.om-m-rating { display:flex; align-items:center; gap:8px; font-size:.9rem; color:var(--foam); } .om-m-rating:empty { display:none; }
.om-stars { color:#f2a31b; letter-spacing:1px; font-size:.82rem; white-space:nowrap; }
.om-rt-n { color:var(--mist); font-size:.8rem; }
.om-m-reviews:empty { display:none; }
.om-m-reviews h4 { font-family:var(--font-title); font-size:1.02rem; color:#b3322b; margin:6px 0 8px; }
.om-rv { padding:10px 0; border-top:1px solid var(--line); }
.om-rv-top { display:flex; flex-wrap:wrap; align-items:center; gap:8px; font-size:.84rem; } .om-rv-top em { margin-left:auto; font-style:normal; color:var(--mist); font-size:.74rem; }
.om-rv p { margin:4px 0 0; font-size:.85rem; line-height:1.55; color:var(--mist); }
.om-rv-empty { color:var(--mist); font-size:.85rem; margin:0; }
.spot-card[data-id] { cursor:pointer; }

/* details modal: fixed height so nothing is cut off; the info column scrolls */
@media (min-width:821px) { .om-modal-card { height:min(92vh,700px); max-height:none; grid-template-rows:minmax(0,1fr); } .om-m-gal { min-height:0; } .om-m-stage { min-height:0; } }

/* spots slider (landing) */
.spots-slider { --pv:4; position:relative; }
.spots-viewport { overflow:hidden; padding:12px 0 10px; }
.spots-slider .spots-grid { display:flex; gap:22px; grid-template-columns:none; transition:opacity .36s ease; }
.spots-slider .spots-grid.sp-out { opacity:0; }
.spots-slider .spot-card { flex:0 0 calc((100% - (var(--pv) - 1) * 22px) / var(--pv)); }
.sp-arrow { position:absolute; top:50%; z-index:5; transform:translateY(-50%); width:44px; height:44px; border-radius:50%; border:0; cursor:pointer; background:rgba(255,255,255,.94); color:#b3322b; font-size:1.05rem; box-shadow:0 8px 22px -6px rgba(0,0,0,.45); display:flex; align-items:center; justify-content:center; transition:background .2s, color .2s, transform .2s; }
.sp-arrow:hover { background:#d6453d; color:#fff; transform:translateY(-50%) scale(1.08); }
.sp-prev { left:-14px; } .sp-next { right:-14px; }
.spots-slider.sp-static .sp-arrow { display:none; }
@media (max-width:900px) { .spots-slider { --pv:2; } }
@media (max-width:520px) { .spots-slider { --pv:1; } .sp-prev { left:4px; } .sp-next { right:4px; } }

.sp-dots { display:flex; justify-content:center; gap:9px; margin-top:12px; }
.sp-dots button { position:relative; width:11px; height:11px; padding:0; border:0; border-radius:999px; background:rgba(255,255,255,.55); cursor:pointer; overflow:hidden; transition:width .35s var(--ease), background .2s; box-shadow:0 1px 6px rgba(0,0,0,.35); }
.sp-dots button:hover { background:rgba(255,255,255,.85); }
.sp-dots button.on { width:42px; background:rgba(255,255,255,.5); }
.sp-dots button i { position:absolute; inset:0; width:0; background:#e8684f; border-radius:inherit; }
.sp-dots button.on.run i { animation:spFill 5s linear forwards; }
.spots-slider:hover .sp-dots button.on.run i { animation-play-state:paused; }
@keyframes spFill { to { width:100%; } }
.spots-slider.sp-static .sp-dots { display:none; }

.spot-rate { margin-top:4px; font-size:.8rem; font-weight:700; color:#fff; text-shadow:0 1px 6px rgba(0,0,0,.7); } .spot-rate i { color:#f2a31b; } .spot-rate span { font-weight:500; opacity:.85; }
.bp-card-rate { font-size:.84rem; font-weight:700; color:var(--foam); } .bp-card-rate i { color:#f2a31b; } .bp-card-rate em { font-style:normal; font-weight:500; color:var(--mist); }