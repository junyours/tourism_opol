@font-face { font-family:'Montserrat'; src:url("{{ asset('fonts/Montserrat.woff2') }}") format('woff2'); font-weight:100 900; font-style:normal; font-display:swap; }

:root {
    /* White + red theme. The variable NAMES are unchanged (so every rule
       below keeps working) — --void is now white, --foam is the dark text
       colour, and the old "teal" accent variables now hold the app red. */
    --void:       #ffffff;
    --void-rgb:   242,234,228;
    --depth:      #f3f6fa;
    --depth-2:    #e8edf3;
    --glow-teal:  #EC1D23;
    --glow-teal-rgb: 214,69,61;
    --glow-teal-dim: #222222;
    --glow-coral: #EC1D23;
    --glow-coral-rgb: 199,62,47;
    --foam:       #222222;
    --mist:       #5f6368;
    --line:       rgba(0,0,0,0.14);
    --shadow-strong: rgba(0,0,0,.22);
    --shadow-soft:   rgba(0,0,0,.3);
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
.nav.scrolled { box-shadow:0 8px 28px -14px rgba(0,0,0,.3); }
.hero-bg-video-overlay, .section-bg-video-overlay, .section-bg-video-overlay-flat, .app-band-card-bg-overlay { background:none !important; }
/* No veil over photos/videos. Wherever a photo is behind the content, switch that area to
   light text + translucent dark "glass" cards so it stays readable without any overlay. */
#panel1[style*="transparent"], .stack-panel[style*="transparent"], .app-band:has(.app-band-card-bg),
body:has(#panel1[style*="transparent"]) .nav:not(.scrolled) {
    --foam:#fff7f3; --mist:#f3e6e0; --line:rgba(255,255,255,.28);
    --depth:rgba(0,0,0,.50); --depth-2:rgba(0,0,0,.62); --void-rgb:8,6,6; --void:#080606;
    --glow-teal:#ff6a5c; --glow-teal-rgb:255,106,92; --glow-teal-dim:#ff8b7f;
}
#panel1[style*="transparent"] h1, #panel1[style*="transparent"] .hero-sub, .stack-panel[style*="transparent"] .section > h2,
.stack-panel[style*="transparent"] .section > p { text-shadow:0 2px 18px rgba(0,0,0,.55); }
.hero-eyebrow, .btn-ghost { backdrop-filter:blur(6px); -webkit-backdrop-filter:blur(6px); }
:is(#panel1[style*="transparent"], .stack-panel[style*="transparent"], .app-band) .btn-primary { background:#EC1D23; color:#fff; }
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
    --foam:#222222; --mist:#6b5a56; --line:rgba(0,0,0,.14);
    --depth:#f3f6fa; --om-card:#f5f8fc; --glow-teal-dim:#EC1D23;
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
    --c:#EC1D23; display:inline-flex; align-items:center; gap:7px; padding:8px 14px; border-radius:999px;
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
    border-radius:14px; box-shadow:0 14px 36px -10px rgba(0,0,0,.3); min-width:220px; padding:6px;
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
.nav.scrolled { padding:6px 5vw; background:rgba(255,255,255,.94); }
.nav-brand { gap:12px; }
.nav-brand-logo { height:92px; width:auto; max-width:120px; object-fit:contain; transition:height .35s var(--ease); filter:drop-shadow(0 3px 8px rgba(0,0,0,.3)); }
.nav.scrolled .nav-brand-logo { height:50px; }
/* the brand name pops in word by word, then wiggles now and then */
.brand-text { display:inline-flex; gap:.28em; font-weight:800; font-size:1.2rem; }
.brand-text .w { display:inline-block; animation:wordPop .7s cubic-bezier(.34,1.56,.64,1) both, wordWiggle 7s ease-in-out 2.5s infinite; }
.brand-text .w:nth-child(1) { animation-delay:.35s, 2.5s; } .brand-text .w:nth-child(2) { animation-delay:.6s, 2.7s; }
.brand-text .w:last-child { color:#ff6a5c; }
.nav.scrolled .brand-text { color:var(--foam); } .nav.scrolled .brand-text .w:last-child { color:#EC1D23; }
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
.om-modal-close { position:absolute; top:12px; right:12px; z-index:6; width:36px; height:36px; border-radius:50%; border:0; background:rgba(255,255,255,.92); color:#222222; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,.25); display:flex; align-items:center; justify-content:center; }
.om-modal-close:hover { background:var(--glow-teal); color:#fff; }
.om-m-gal { background:#1a0d0a; display:flex; flex-direction:column; min-height:0; }
.om-m-stage { position:relative; flex:1; min-height:300px; overflow:hidden; touch-action:pan-y; cursor:zoom-in; user-select:none; }
.om-m-track { display:flex; height:100%; transition:transform .38s var(--ease); }
.om-m-track > div { flex:0 0 100%; height:100%; background-size:cover; background-position:center; }
.om-m-track > div.empty { display:flex; align-items:center; justify-content:center; color:#fff; opacity:.5; font-size:3rem; background:linear-gradient(135deg,#3a1d17,#1a0d0a); }
.om-m-arrow { position:absolute; top:50%; transform:translateY(-50%); z-index:4; width:40px; height:40px; border-radius:50%; border:0; background:rgba(255,255,255,.9); color:#222222; cursor:pointer; box-shadow:0 2px 10px rgba(0,0,0,.3); display:flex; align-items:center; justify-content:center; }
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
#fxProgress { position:fixed; top:0; left:0; height:3px; width:100%; z-index:300; transform-origin:0 50%; transform:scaleX(0); background:linear-gradient(90deg,#ff8a7e,#EC1D23); pointer-events:none; }
body.map-focus #fxProgress { opacity:0; }
.fx-top { position:fixed; right:18px; bottom:20px; z-index:90; width:42px; height:42px; border-radius:50%; border:0; background:#EC1D23; color:#fff; font-size:1.05rem; cursor:pointer; box-shadow:0 8px 22px -6px rgba(236,29,35,.6); display:flex; align-items:center; justify-content:center; opacity:0; transform:translateY(14px); pointer-events:none; transition:opacity .3s, transform .3s; }
.fx-top.show { opacity:1; transform:none; pointer-events:auto; }
.fx-top:hover { background:#222222; }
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
.hero h1 .hl, .hero h1 em { color:#EC1D23; font-style:normal; }
.hero-sub { font-size:clamp(1rem,1.5vw,1.2rem); font-weight:500; max-width:46ch; margin-bottom:28px; }
.hero-actions { justify-content:flex-start; gap:14px; }
.hero-actions .btn-primary { padding:16px 34px; border-radius:16px; font-size:1rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; box-shadow:0 14px 34px -12px rgba(236,29,35,.7); }
.hero-actions .btn-ghost { padding:15px 26px; border-radius:16px; font-weight:700; }
.stats { justify-content:flex-start; }
@media (max-width:900px) { .hero { padding-left:6vw; } .hero h1 { max-width:none; } }

/* section links in the header (desktop) */
.nav-links { display:flex; align-items:center; gap:clamp(14px,2.2vw,34px); margin-left:auto; margin-right:clamp(12px,2vw,28px); }
.nav-links a { position:relative; padding:6px 0; font-family:var(--font-text); font-weight:600; font-size:.86rem; color:var(--foam); white-space:nowrap; text-shadow:0 1px 8px rgba(0,0,0,.25); transition:color .2s; }
.nav-links a::after { content:''; position:absolute; left:0; right:0; bottom:0; height:2px; border-radius:2px; background:#EC1D23; transform:scaleX(0); transform-origin:left; transition:transform .3s var(--ease); }
.nav-links a:hover, .nav-links a.on { color:var(--glow-teal); }
.nav-links a:hover::after, .nav-links a.on::after { transform:scaleX(1); }
.nav:not(.scrolled) .nav-links a { text-shadow:0 1px 8px rgba(0,0,0,.35); }
@media (max-width:1000px) { .nav-links { display:none; } }
body.map-focus .nav-links { pointer-events:none; }

.nav-links a { display:inline-flex; align-items:center; gap:7px; }
.nav-links a i { color:#ff6a5c; font-size:1rem; transition:transform .25s var(--ease); }
.nav.scrolled .nav-links a i { color:#EC1D23; }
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
h2 .hl { color:#EC1D23; font-style:normal; }
.section-eyebrow, .hero-eyebrow { font-family:var(--font-hl) !important; font-weight:600; letter-spacing:.02em; text-transform:none; font-size:1.05rem; }

/* ═══ BARANGAY MAP ═══ */
.bm-section { position:relative; z-index:2; background:#ffffff; padding:84px 5vw 64px; }
.bm-wrap { max-width:1180px; margin:0 auto; display:grid; grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr); gap:clamp(24px,4vw,56px); align-items:center; }
.bm-section { --foam:#222222; --mist:#6b5a56; --line:rgba(0,0,0,.14); --glow-teal:#EC1D23; --glow-teal-rgb:214,69,61; --glow-coral:#EC1D23; }
.bm-text h2 { font-size:clamp(1.8rem,3.6vw,2.8rem); font-weight:800; color:var(--foam); margin-bottom:12px; max-width:14ch; }
.bm-text .section-lede { color:var(--mist); margin-bottom:20px; max-width:44ch; }
.bm-chips { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:20px; }
.bm-chips button { padding:7px 14px; border-radius:999px; border:1.5px solid var(--line); background:#f5f8fc; color:var(--foam); font-family:var(--font-text); font-weight:600; font-size:.78rem; cursor:pointer; transition:all .18s; }
.bm-chips button:hover, .bm-chips button.on { background:#e8684f; border-color:#e8684f; color:#fff; }
.bm-card { min-height:132px; border-radius:18px; background:#f5f8fc; border:1.5px solid var(--line); padding:20px 22px; display:flex; align-items:center; box-shadow:0 18px 40px -26px rgba(0,0,0,.35); }
.bm-card-empty { color:var(--mist); font-size:.9rem; display:flex; align-items:center; gap:10px; } .bm-card-empty i { color:#EC1D23; }
.bm-card-body { width:100%; } .bm-card-body[hidden], .bm-tag[hidden] { display:none; }
.bm-card-name { font-family:var(--font-title); font-size:1.5rem; font-weight:800; color:var(--foam); margin-bottom:10px; }
.bm-counts { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
.bm-counts span { display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:999px; font-size:.78rem; font-weight:700; background:#f0e6e1; color:var(--foam); }
.bm-counts i { font-size:.85rem; }
.bm-go { border:none; cursor:pointer; padding:11px 22px; border-radius:14px; font-size:.85rem; }
.bm-go[hidden] { display:none; }
.bm-mapcard { position:relative; border-radius:26px; overflow:hidden; background:#8f2a24; box-shadow:0 30px 70px -30px rgba(0,0,0,.65); border:2px solid #fff; }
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
.bm-pop-card { position:relative; width:min(430px,100%); max-height:92vh; overflow:auto; border-radius:22px; background:#f5f8fc; box-shadow:0 30px 80px -20px rgba(0,0,0,.6); animation:omPop .3s var(--ease); }
.bm-pop-x { position:absolute; top:12px; right:12px; z-index:3; width:36px; height:36px; border-radius:50%; border:0; cursor:pointer; background:rgba(255,255,255,.92); color:#222222; box-shadow:0 2px 10px rgba(0,0,0,.25); display:flex; align-items:center; justify-content:center; }
.bm-pop-x:hover { background:#EC1D23; color:#fff; }
.bm-pop-img { height:200px; background:linear-gradient(155deg,#e8684f,#8f2a24) center/cover no-repeat; display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,.7); font-size:2.6rem; }
.bm-pop-img.has { font-size:0; }
.bm-pop-body { padding:20px 24px 24px; display:flex; flex-direction:column; gap:10px; }
.bm-pop-eyebrow { font-family:var(--font-hl); color:#EC1D23; font-size:1rem; }
.bm-pop-name { font-family:var(--font-title); font-size:1.9rem; color:#222222; margin:0; line-height:1.05; }
.bm-pop-desc { margin:0; font-size:.88rem; line-height:1.65; color:var(--mist); }
.bm-pop-top { font-size:.82rem; color:var(--foam); } .bm-pop-top:empty { display:none; } .bm-pop-top b { color:#222222; }
.bm-pop .bm-go { justify-content:center; margin-top:4px; }
.bm-pop .bm-counts { margin-bottom:0; }


/* ═══ BARANGAY PAGE ═══ */
.bp { --om-card:#f5f8fc; --depth:#f3f6fa; padding-top:0; min-height:100vh; }
.bp-hero, .bp-mapsec, .bp-famsec, .bp-seesec, .bp-appcta { max-width:1180px; margin:0 auto; padding:0 5vw; }
.bp-crumb { font-family:var(--font-text); font-weight:700; font-size:.92rem; letter-spacing:.02em; text-transform:uppercase; color:#EC1D23; margin-bottom:6px; }
.bp-crumb a { color:inherit; } .bp-crumb a:hover { text-decoration:underline; }
.bp h1 { font-size:clamp(2.6rem,6.4vw,5rem); font-weight:800; line-height:1; letter-spacing:-.02em; color:#222222; margin:0 0 18px; }
.bp-desc { max-width:68ch; font-size:1rem; line-height:1.75; color:var(--mist); margin-bottom:18px; }
.bp-counts { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:34px; }
.bp-counts span { display:inline-flex; align-items:center; gap:7px; padding:8px 16px; border-radius:999px; background:#f5f8fc; border:1.5px solid var(--line); font-weight:700; font-size:.84rem; color:var(--foam); }
.bp h2 { font-size:clamp(1.6rem,3vw,2.3rem); font-weight:800; color:#222222; margin:0 0 8px; }
.bp-sub { color:var(--mist); margin-bottom:18px; max-width:62ch; }
.bp-mapsec { margin-bottom:56px; scroll-margin-top:90px; }
.bp-slot { height:clamp(480px,74vh,740px); }
.bp-slot .om-card { border-radius:22px; }
.bp-tabs { display:flex; flex-wrap:wrap; gap:8px; margin:6px 0 22px; }
.bp-tab { padding:8px 16px; border-radius:999px; border:1.5px solid var(--line); background:#f5f8fc; color:var(--foam); font-family:var(--font-text); font-weight:700; font-size:.82rem; cursor:pointer; }
.bp-tab b { margin-left:6px; opacity:.6; font-weight:700; }
.bp-tab:hover, .bp-tab.on { background:#EC1D23; border-color:#EC1D23; color:#fff; }
.bp-cards { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:22px; margin-bottom:60px; }
.bp-card { display:flex; flex-direction:column; gap:10px; padding:0; border:0; background:none; cursor:pointer; text-align:center; font-family:inherit; }
.bp-card-img { position:relative; display:flex; align-items:center; justify-content:center; width:100%; aspect-ratio:1/1; border-radius:20px; overflow:hidden; background:#e8edf3 center/cover no-repeat; transition:transform .35s var(--ease), box-shadow .35s var(--ease); font-size:2.4rem; color:#222222; }
.bp-card:hover .bp-card-img { transform:translateY(-6px); box-shadow:0 22px 40px -20px rgba(0,0,0,.55); }
.bp-card-badge { position:absolute; left:12px; top:12px; padding:4px 11px; border-radius:999px; color:#fff; font-size:.7rem; font-weight:700; font-family:var(--font-text); }
.bp-card-name { font-family:var(--font-title); font-weight:700; font-size:1.02rem; color:#222222; line-height:1.25; }
.bp-empty { grid-column:1/-1; padding:30px; text-align:center; color:var(--mist); border:1.5px dashed var(--line); border-radius:18px; }
.bp-appcta { margin-bottom:60px; }
.bp-appcta > div { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:16px; padding:26px 30px; border-radius:22px; background:#f5f8fc; border:1.5px solid var(--line); }
.bp-appcta strong { font-family:var(--font-title); font-size:1.2rem; color:#222222; display:block; margin-bottom:4px; } .bp-appcta span { color:var(--mist); font-size:.92rem; }
.bp-appcta a.btn-primary { text-decoration:none; }
@media (max-width:820px) { .bp-slot { height:calc(100vh - 140px); min-height:480px; } .bp-cards { grid-template-columns:repeat(2,1fr); gap:14px; } }

/* full-view map mode */
body.map-focus .bp-mapsec { position:relative; z-index:900; }
body.map-focus .bp-slot .om-card.is-focus { border-radius:20px; }
.bp-slot .om-card:not(.is-focus) .om-exit { display:none; }

/* barangay name as a dropdown in the page title */
.bp h1 { position:relative; }
.bp-h1btn { display:inline-flex; align-items:center; gap:.22em; padding:0; border:0; background:none; color:inherit; font:inherit; letter-spacing:inherit; cursor:pointer; text-align:left; }
.bp-h1btn i { font-size:.4em; margin-top:.35em; padding:.5em .62em; border-radius:50%; background:#f5f8fc; border:1.5px solid var(--line); color:#EC1D23; transition:transform .25s var(--ease), background .2s; }
.bp-h1btn:hover i, .bp-h1btn.open i { background:#EC1D23; color:#fff; }
.bp-h1btn.open i { transform:rotate(180deg); }
.bp-title-menu { position:absolute; left:0; top:calc(100% + 4px); z-index:60; width:min(560px,92vw); max-height:60vh; overflow:auto; display:none; grid-template-columns:repeat(auto-fill,minmax(150px,1fr)); gap:6px; padding:12px; background:#f5f8fc; border:1.5px solid var(--line); border-radius:18px; box-shadow:0 26px 60px -24px rgba(0,0,0,.55); font-size:1rem; letter-spacing:0; }
.bp-title-menu.show { display:grid; }
.bp-title-opt { padding:9px 12px; border:0; border-radius:10px; background:none; text-align:left; font-family:var(--font-text); font-weight:600; font-size:.88rem; color:var(--foam); cursor:pointer; }
.bp-title-opt:hover { background:#f0e1da; } .bp-title-opt.on { background:#EC1D23; color:#fff; }

.bp-title-opt i { margin-right:6px; }
.bp-title-opt[data-id=""] { grid-column:1/-1; border-bottom:1px solid var(--line); border-radius:10px 10px 0 0; margin-bottom:4px; }

/* ratings + reviews inside the details modal */
.om-m-rating { display:flex; align-items:center; gap:8px; font-size:.9rem; color:var(--foam); } .om-m-rating:empty { display:none; }
.om-stars { color:#f2a31b; letter-spacing:1px; font-size:.82rem; white-space:nowrap; }
.om-rt-n { color:var(--mist); font-size:.8rem; }
.om-m-reviews:empty { display:none; }
.om-m-reviews h4 { font-family:var(--font-title); font-size:1.02rem; color:#222222; margin:6px 0 8px; }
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
.sp-arrow { position:absolute; top:50%; z-index:5; transform:translateY(-50%); width:44px; height:44px; border-radius:50%; border:0; cursor:pointer; background:rgba(255,255,255,.94); color:#222222; font-size:1.05rem; box-shadow:0 8px 22px -6px rgba(0,0,0,.45); display:flex; align-items:center; justify-content:center; transition:background .2s, color .2s, transform .2s; }
.sp-arrow:hover { background:#EC1D23; color:#fff; transform:translateY(-50%) scale(1.08); }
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

/* hero photo + famous attractions */
.bp-hero-grid { display:grid; grid-template-columns:minmax(0,1.25fr) minmax(0,1fr); gap:clamp(24px,4vw,56px); align-items:center; margin-bottom:46px; }
.bp-hero-grid .bp-counts { margin-bottom:18px; }
.bp-photo { margin:0; position:relative; aspect-ratio:4/3; border-radius:26px; background:#e8edf3 center/cover no-repeat; box-shadow:0 26px 50px -26px rgba(0,0,0,.55); overflow:hidden; }
.bp-photo figcaption { position:absolute; left:14px; bottom:14px; display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:999px; background:#f5f8fc; color:#222222; font-family:var(--font-text); font-weight:700; font-size:.8rem; }
.bp-hl { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
.bp-hl:empty { display:none; }
.bp-hl-label { font-family:var(--font-text); font-weight:700; font-size:.78rem; text-transform:uppercase; letter-spacing:.06em; color:#EC1D23; }
.bp-hl span:not(.bp-hl-label) { padding:6px 13px; border-radius:999px; background:#fde3e4; color:#222222; font-weight:700; font-size:.8rem; }
.bp-famsec { margin-bottom:52px; }
.bp-famgrid { display:grid; grid-template-columns:repeat(auto-fit,minmax(260px,1fr)); gap:22px; }
.bp-fam { display:flex; flex-direction:column; text-align:left; padding:0; border:0; border-radius:22px; overflow:hidden; background:#f5f8fc; box-shadow:0 14px 34px -24px rgba(0,0,0,.5); cursor:pointer; font-family:inherit; transition:transform .35s var(--ease), box-shadow .35s var(--ease); }
.bp-fam:hover { transform:translateY(-6px); box-shadow:0 26px 44px -24px rgba(0,0,0,.6); }
.bp-fam-img { position:relative; display:flex; align-items:center; justify-content:center; aspect-ratio:16/10; background:#e8edf3 center/cover no-repeat; font-size:2.4rem; color:#EC1D23; }
.bp-fam-rank { position:absolute; left:12px; top:12px; padding:4px 12px; border-radius:999px; background:#EC1D23; color:#fff; font-weight:800; font-size:.78rem; }
.bp-fam-body { display:flex; flex-direction:column; gap:7px; padding:16px 18px 18px; }
.bp-fam-name { font-family:var(--font-title); font-weight:700; font-size:1.2rem; color:#222222; line-height:1.2; }
.bp-fam-desc { color:var(--mist); font-size:.9rem; line-height:1.55; }
.bp-fam-go { margin-top:4px; font-weight:700; font-size:.85rem; color:#EC1D23; }
@media (max-width:820px) { .bp-hero-grid { grid-template-columns:1fr; } .bp-photo { order:-1; } }

/* full-width banner like the sample */
.bp-photo { width:100%; height:clamp(260px,52vh,520px); aspect-ratio:auto; border-radius:0; box-shadow:none; margin:0 0 clamp(26px,4vw,44px); }
.bp-photo figcaption { left:max(5vw,calc((100% - 1180px)/2 + 5vw)); bottom:18px; }
.bp-hero-grid { grid-template-columns:1fr; margin-bottom:34px; }
.bp-hero-text { max-width:860px; }
.bp-desc { max-width:78ch; }
body.has-banner #mainNav { background:#ffffff; box-shadow:0 6px 24px -16px rgba(0,0,0,.5); }
body.has-banner .bp-photo { margin-top:0; }
body.has-banner .bp { padding-top:clamp(64px,9vh,84px) !important; }

.bp-photo { background:#e8edf3; }
.bp-slide { position:absolute; inset:0; background:center/cover no-repeat; opacity:0; transition:opacity .9s ease; }
.bp-slide.on { opacity:1; }
.bp-photo figcaption { z-index:2; }
.bp-dots { position:absolute; right:max(5vw,calc((100% - 1180px)/2 + 5vw)); bottom:22px; display:flex; gap:8px; z-index:2; }
.bp-dots button { width:10px; height:10px; padding:0; border-radius:999px; border:0; background:#f5f8fc; opacity:.6; cursor:pointer; transition:width .3s, opacity .3s; }
.bp-dots button.on { width:26px; opacity:1; background:#EC1D23; }
.bp-photo figcaption { cursor:pointer; transition:background .2s,color .2s; } .bp-photo figcaption:hover { background:#EC1D23; color:#fff; }

/* title as the hero */
.bp-photo { height:clamp(340px,64vh,600px); overflow:visible; }
.bp-photo::after { content:""; position:absolute; inset:0; background:linear-gradient(to top, rgba(0,0,0,.62) 0%, rgba(0,0,0,.28) 38%, rgba(0,0,0,0) 62%); pointer-events:none; z-index:1; }
.bp-slide { background-position:center 35%; }
.bp-herotitle { position:absolute; left:0; right:0; bottom:clamp(22px,5vh,48px); z-index:3; max-width:1180px; margin:0 auto; padding:0 5vw; }
.bp-herotitle .bp-crumb, .bp-herotitle .bp-crumb a { color:#fff; text-shadow:0 2px 10px rgba(0,0,0,.45); }
.bp-herotitle h1 { color:#fff; margin:0; text-shadow:0 4px 24px rgba(0,0,0,.45); }
.bp-herotitle .bp-h1btn { color:#fff; }
.bp-photo figcaption { left:auto; right:max(5vw,calc((100% - 1180px)/2 + 5vw)); bottom:auto; top:20px; z-index:3; }
.bp-dots { right:auto; left:50%; transform:translateX(-50%); bottom:14px; z-index:3; }
.bp-hero { padding-top:6px; }
.bp-desc { font-size:1.12rem; line-height:1.85; color:#4f403b; max-width:74ch; }
body.has-banner .bp-hero-grid { margin-bottom:26px; }
/* show more of the photo */
.bp-photo { height:clamp(340px,min(58vw,80vh),820px); }
.bp-slide { background-position:center 28%; }
@media (max-width:820px) { .bp-photo { height:clamp(300px,78vw,460px); } }

.bp-desc { white-space:pre-line; max-width:78ch; }
.bp-desc.clamp:not(.open) { display:-webkit-box; -webkit-line-clamp:7; -webkit-box-orient:vertical; overflow:hidden; }
.bp-more { margin:-8px 0 20px; padding:0; border:0; background:none; color:#EC1D23; font-family:var(--font-text); font-weight:700; font-size:.92rem; cursor:pointer; }

/* separate sections + "more like this" band */
.bp-seesec { margin-bottom:46px; }
.bp-seesec h2 { margin-bottom:16px; }
.bp-seesec .bp-cards { margin-bottom:0; }
.bp-others { background:#EC1D23; padding:clamp(40px,6vw,70px) 0; margin:10px 0 56px; }
.bp-others-in { max-width:1180px; margin:0 auto; padding:0 5vw; }
.bp-others-eyebrow { color:#fff; font-family:var(--font-text); font-weight:700; font-size:1rem; opacity:.9; }
.bp-others h2 { color:#fff; margin:0 0 24px; }
.bp-othgrid { display:grid; grid-template-columns:repeat(auto-fill,minmax(210px,1fr)); gap:22px; }
.bp-oth { display:flex; flex-direction:column; gap:9px; padding:0; border:0; background:none; cursor:pointer; text-align:center; font-family:inherit; }
.bp-oth-img { display:flex; align-items:center; justify-content:center; aspect-ratio:4/3; border-radius:18px; background:#f6a3a6 center/cover no-repeat; color:#fff; font-size:2rem; transition:transform .35s var(--ease); }
.bp-oth:hover .bp-oth-img { transform:translateY(-5px); }
.bp-oth-name { color:#fff; font-family:var(--font-title); font-weight:700; font-size:1.05rem; }

.bp-photo { background:linear-gradient(135deg,#f6a3a6,#EC1D23 60%,#222222); }
/* compact menu bar on the barangay page */
body.has-banner .nav { padding:6px 5vw; }
body.has-banner .nav .nav-brand-logo { height:48px; max-width:96px; }
body.has-banner .nav .brand-text { font-size:.95rem; }
body.has-banner .nav-links { gap:clamp(12px,1.8vw,26px); }
body.has-banner .nav-links a { font-size:.82rem; }
body.has-banner .bp { padding-top:64px !important; }


.txt-fade{opacity:0;transition:opacity 1.8s ease}
.txt-fade.in{opacity:1}

/* ═══ NEW THEME — white base, logo colours as accents ═══ */
:root { --c-red:#EC1D23; --c-yellow:#FDB515; --c-green:#36B449; --c-blue:#28A9E2;  --c-ink:#222222; --glow-teal-dim:#C4151B; }
/* normal-flow sections (no more full-page stacking) */
.stack-wrap { height:auto !important; position:relative; }
.stack-panel { position:relative !important; height:auto !important; overflow:visible !important; transform:none !important; filter:none !important; justify-content:flex-start; }
.hero-sticky-media { position:absolute !important; inset:0; height:100% !important; margin:0 !important; }
/* home video banner: a banner, not a full page */
.stack-wrap:has(#panel1) { height:clamp(560px,92vh,900px) !important; overflow:hidden; }
#panel1 { height:100% !important; justify-content:center; }
.hero { padding:110px 6vw 40px; }
.hero h1 { font-size:clamp(2rem,4.8vw,3.7rem); }
.hero-bg-video-overlay, .hero-panel-photo-bg + * { background:linear-gradient(180deg,rgba(0,0,0,.38) 0%,rgba(0,0,0,.12) 45%,rgba(0,0,0,.5) 100%) !important; }
/* white content sections */
#panel2:not([style*="transparent"]), #panel3:not([style*="transparent"]), #panel4:not([style*="transparent"]), #panel5:not([style*="transparent"]) { background:#fff !important; --foam:#222222; --mist:#5f6368; --line:rgba(0,0,0,.12); --depth:#f3f6fa; --depth-2:#e8edf3; --void:#fff; --void-rgb:255,255,255; --glow-teal:#EC1D23; --glow-teal-rgb:236,29,35; --glow-teal-dim:#C4151B; }
#panel3:not([style*="transparent"]), #panel5:not([style*="transparent"]) { background:#edf2f8 !important; }
#panel2:not([style*="transparent"]) .btn-ghost, #panel3:not([style*="transparent"]) .btn-ghost, #panel4:not([style*="transparent"]) .btn-ghost, #panel5:not([style*="transparent"]) .btn-ghost { color:var(--foam); border-color:var(--line); background:#fff; }
.stack-panel .section { padding-top:72px; padding-bottom:72px; }
.section-eyebrow { font-weight:700; }
#events .section-eyebrow { color:#1B8DC0; } #events .section-eyebrow::before { background:var(--c-blue); height:3px; width:28px; }
#about .section-eyebrow { color:#2B8F3A; } #about .section-eyebrow::before { background:var(--c-green); height:3px; width:28px; }
#highlights .section-eyebrow { color:#B27A00; } #highlights .section-eyebrow::before { background:var(--c-yellow); height:3px; width:28px; }
#spots .section-eyebrow { color:#C4151B; } #spots .section-eyebrow::before { background:var(--c-red); height:3px; width:28px; }
/* white separator band right under the banner */
.glance { background:#fff; padding:54px 6vw 46px; }
.glance-in { max-width:1180px; margin:0 auto; }
.g-eyebrow, .news-eyebrow { font-family:var(--font-text); font-weight:700; font-size:1.05rem; color:var(--c-blue); margin-bottom:2px; }
.glance h2, .news-sec h2 { font-size:clamp(1.8rem,3.6vw,2.6rem); font-weight:800; color:var(--c-ink); margin:0 0 22px; }
.glance .stats { padding:0; max-width:none; gap:22px; animation:none; }
.glance .stat-item { display:flex; flex-direction:column; align-items:flex-start; text-align:left; padding:6px 0 0 18px; border-left:4px solid var(--c-red); }
.glance .stat-item:nth-child(2) { border-color:var(--c-blue); } .glance .stat-item:nth-child(3) { border-color:var(--c-yellow); } .glance .stat-item:nth-child(4) { border-color:var(--c-green); }
.glance .stat-val { color:var(--c-ink); font-family:var(--font-title); font-size:clamp(1.8rem,3.4vw,2.6rem); }
.glance .stat-lbl { font-size:.8rem; font-weight:700; color:var(--mist); letter-spacing:.06em; }
@media (max-width:700px) { .glance .stats { grid-template-columns:repeat(2,1fr); } }
/* news */
.news-sec { background:#fff; padding:56px 6vw 70px; border-top:1px solid #eef1f6; }
.news-in { max-width:1180px; margin:0 auto; }
.news-feat { display:grid; grid-template-columns:minmax(0,1.05fr) minmax(0,1fr); gap:clamp(22px,4vw,48px); align-items:center; margin-bottom:34px; }
.news-img { aspect-ratio:3/2; border-radius:22px; background:#e8edf3 center/cover no-repeat; box-shadow:0 20px 44px -26px rgba(0,0,0,.5); }
.news-tag { display:inline-block; padding:8px 18px; background:var(--c-red); color:#fff; font-family:var(--font-text); font-weight:800; font-size:.78rem; letter-spacing:.04em; text-transform:uppercase; margin-bottom:14px; }
.news-feat h3 { font-size:clamp(1.4rem,2.6vw,2rem); line-height:1.3; color:var(--c-ink); margin-bottom:12px; }
.news-date { font-family:var(--font-text); font-weight:800; font-size:.82rem; letter-spacing:.04em; text-transform:uppercase; color:var(--c-blue); margin-bottom:10px; }
.news-ex { color:var(--mist); line-height:1.7; font-size:.96rem; margin-bottom:18px; }
.news-btn { display:inline-flex; align-items:center; gap:8px; padding:12px 28px; border:0; border-radius:999px; background:var(--c-red); color:#fff; font-family:var(--font-text); font-weight:800; font-size:.85rem; letter-spacing:.04em; text-transform:uppercase; cursor:pointer; transition:transform .25s var(--ease), background .25s; }
.news-btn:hover { transform:translateY(-2px); background:#C4151B; }
.news-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:24px; }
.news-card { display:flex; flex-direction:column; gap:10px; padding:0; border:0; background:none; text-align:left; cursor:pointer; font-family:inherit; }
.news-card .news-img { aspect-ratio:16/10; border-radius:18px; box-shadow:none; transition:transform .35s var(--ease); }
.news-card:hover .news-img { transform:translateY(-5px); }
.news-card h4 { font-size:1.05rem; line-height:1.35; color:var(--c-ink); }
.news-modal { position:fixed; inset:0; z-index:1200; display:none; align-items:center; justify-content:center; padding:20px; background:rgba(0,0,0,.55); }
.news-modal.show { display:flex; }
.news-mcard { position:relative; width:min(760px,100%); max-height:90vh; overflow:auto; background:#fff; border-radius:22px; box-shadow:0 30px 80px -20px rgba(0,0,0,.5); }
.news-mimg { aspect-ratio:16/8; background:#e8edf3 center/cover no-repeat; }
.news-mbody { padding:24px 28px 30px; }
.news-mbody h3 { font-size:1.6rem; line-height:1.3; color:var(--c-ink); margin-bottom:10px; }
.news-mtext { white-space:pre-line; color:#3a3a3a; line-height:1.8; }
.news-mx { position:absolute; right:14px; top:14px; width:38px; height:38px; border-radius:50%; border:0; background:#fff; color:var(--c-ink); font-size:1.1rem; cursor:pointer; box-shadow:0 4px 14px rgba(0,0,0,.25); z-index:2; }
@media (max-width:820px) { .news-feat { grid-template-columns:1fr; } }
.news-top { display:flex; align-items:flex-end; justify-content:space-between; gap:16px; flex-wrap:wrap; }
.news-all { display:inline-flex; padding:10px 26px; border-radius:999px; background:var(--c-blue); color:#fff; font-family:var(--font-text); font-weight:800; font-size:.8rem; letter-spacing:.05em; text-transform:uppercase; margin-bottom:22px; transition:transform .25s var(--ease), background .25s; }
.news-all:hover { transform:translateY(-2px); background:#1B8DC0; }
.news-feat h3 a:hover { color:var(--c-red); } .news-card, .news-btn { text-decoration:none; }
a.news-img { display:block; }
.np { padding-top:110px; min-height:100vh; background:#fff; }
.np.has-photo { padding-top:64px; }
.np-banner { height:clamp(260px,48vh,480px); background:#e8edf3 center/cover no-repeat; margin-bottom:34px; }
.np-wrap { max-width:960px; margin:0 auto; padding:0 5vw; }
.np-crumb { font-family:var(--font-text); font-weight:700; font-size:.88rem; letter-spacing:.02em; text-transform:uppercase; color:var(--c-red); margin-bottom:10px; }
.np-crumb a:hover { text-decoration:underline; }
.np h1 { font-size:clamp(1.9rem,4.4vw,3.2rem); line-height:1.15; font-weight:800; color:var(--c-ink); margin:0 0 14px; }
.np-date { font-family:var(--font-text); font-weight:800; font-size:.85rem; letter-spacing:.05em; text-transform:uppercase; color:var(--c-blue); margin-bottom:22px; }
.np-body { white-space:pre-line; color:#3a3a3a; line-height:1.85; font-size:1.02rem; margin-bottom:54px; }
.np-lead { color:var(--mist); max-width:62ch; margin-bottom:30px; }
.np-list { display:grid; grid-template-columns:repeat(auto-fill,minmax(250px,1fr)); gap:26px; max-width:1180px; margin:0 auto; padding:0 5vw 70px; }
.np-more { background:var(--c-red); padding:clamp(36px,5vw,64px) 0; }
.np-more-in { max-width:1180px; margin:0 auto; padding:0 5vw; }
.np-more .g-eyebrow { color:#fff; opacity:.92; } .np-more h2 { color:#fff; margin:0 0 22px; font-size:clamp(1.7rem,3.4vw,2.4rem); }
.np-mgrid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:22px; }
.np-more .news-card h4, .np-more .news-date { color:#fff; }

/* narrower white sections */
.glance { padding:34px 6vw 30px; }
.glance-in, .news-in { max-width:1040px; }
.news-sec { padding:38px 6vw 46px; }
.glance h2, .news-sec h2 { font-size:clamp(1.4rem,2.5vw,1.9rem); margin-bottom:16px; }
.g-eyebrow, .news-eyebrow { font-size:.95rem; }
.glance .stats { gap:16px; }
.glance .stat-val { font-size:clamp(1.5rem,2.6vw,2rem); }
.glance .stat-item { padding-left:14px; }
.news-feat { gap:clamp(18px,3vw,34px); margin-bottom:24px; }
.news-feat h3 { font-size:clamp(1.2rem,2.1vw,1.6rem); }
.news-img { box-shadow:none; }
.news-grid { gap:18px; }

/* softer than pure white: off-white page, alternating light blue-gray bands */
body { background:#f4f7fb; }
.news-sec { background:#edf2f8; border-top:0; }
.glance { background:#fff; }
.news-img, .np-banner { background-color:#dfe7f0; }

/* use the logo colours: each section gets its own tint + accent */
.news-sec { background:#e6f5fc; }
#panel3:not([style*="transparent"]) { background:#e8f6ea !important; }
#panel4:not([style*="transparent"]) { background:#fff6d9 !important; }
#panel5:not([style*="transparent"]) { background:#fdeaea !important; }
.section h2::after { content:''; display:block; width:56px; height:5px; border-radius:3px; margin-top:12px; background:var(--c-red); }
#events h2::after { background:var(--c-blue); } #about h2::after { background:var(--c-green); } #highlights h2::after { background:var(--c-yellow); } #spots h2::after { background:var(--c-red); }
.news-sec h2::after, .glance h2::after { content:''; display:block; width:56px; height:5px; border-radius:3px; margin-top:10px; background:var(--c-blue); }
.glance h2::after { background:var(--c-red); }
.nav-links a:nth-child(1) i { color:var(--c-red); } .nav-links a:nth-child(2) i { color:var(--c-blue); } .nav-links a:nth-child(3) i { color:var(--c-yellow); } .nav-links a:nth-child(4) i { color:var(--c-green); } .nav-links a:nth-child(5) i { color:var(--c-red); } .nav-links a:nth-child(6) i { color:var(--c-blue); }
.nav-links a::after { background:var(--c-blue); }
.footer { border-top:5px solid var(--c-red); }


/* ═══ SPOTS — COMPASS ═══ */
.cp-wrap { position:relative; width:100%; display:flex; flex-direction:column; align-items:center; margin:8px 0 0; }
.cp-stage { --st:min(calc(100vw - 600px),calc(100svh - 195px),900px); --cw:clamp(64px,calc(var(--st)*.175),150px); position:relative; width:var(--st); height:var(--st); margin:0 auto; touch-action:manipulation; }
.cp-ring-bg { position:absolute; inset:5%; border-radius:50%; border:2px dashed rgba(34,34,34,.16); pointer-events:none; }
.cp-ring-bg::after { content:''; position:absolute; inset:9%; border-radius:50%; border:1px solid rgba(34,34,34,.08); }
.cp-ring-bg::before { content:''; position:absolute; inset:-1.6%; border-radius:50%; background:conic-gradient(from 0deg,#EC1D23 0 25%,#FDB515 0 50%,#36B449 0 75%,#28A9E2 0 100%); -webkit-mask:radial-gradient(farthest-side,transparent calc(100% - 4px),#000 calc(100% - 3px)); mask:radial-gradient(farthest-side,transparent calc(100% - 4px),#000 calc(100% - 3px)); opacity:.55; animation:cpSpinSlow 60s linear infinite; }
@keyframes cpSpinSlow { to { transform:rotate(360deg); } }

/* compass dial (SVG face + SVG needle) */
.cp-dial { position:absolute; left:50%; top:50%; width:calc(var(--st)*.56); height:calc(var(--st)*.56); transform:translate(-50%,-50%); z-index:5; filter:drop-shadow(0 22px 22px rgba(0,0,0,.35)); }
.cp-dial svg, .cp-needle svg { display:block; width:100%; height:100%; }
.cp-needle { position:absolute; left:50%; top:50%; width:calc(var(--st)*.56); height:calc(var(--st)*.56); margin:calc(var(--st)*-.28) 0 0 calc(var(--st)*-.28); z-index:6; will-change:transform; pointer-events:none; }
.cp-needle svg { filter:drop-shadow(0 5px 4px rgba(0,0,0,.4)); }
.cp-hub { position:absolute; left:50%; top:50%; width:calc(var(--st)*.05); height:calc(var(--st)*.05); transform:translate(-50%,-50%); border-radius:50%; border:0; padding:0; cursor:pointer; z-index:8;
  background:radial-gradient(circle at 35% 30%,#fff 0,#ffd87a 38%,#FDB515 70%,#d89400 100%); box-shadow:0 0 0 calc(var(--st)*.006) #fff,0 4px 10px rgba(0,0,0,.4); transition:transform .25s var(--ease), box-shadow .25s; }
.cp-hub:hover, .cp-hub:focus-visible { transform:translate(-50%,-50%) scale(1.2); box-shadow:0 0 0 calc(var(--st)*.006) #fff,0 0 0 calc(var(--st)*.022) rgba(253,181,21,.45),0 4px 12px rgba(0,0,0,.4); outline:none; }
.cp-hub:disabled { cursor:default; transform:translate(-50%,-50%) scale(.92); }
.cp-hint { position:absolute; left:50%; top:calc(50% + var(--st)*.05); transform:translate(-50%,6px); z-index:9; background:#222; color:#fff; font-size:.7rem; font-weight:700; padding:4px 10px; border-radius:999px; opacity:0; pointer-events:none; transition:opacity .2s, transform .2s; white-space:nowrap; }
.cp-hub:hover ~ .cp-hint, .cp-hub:focus-visible ~ .cp-hint { opacity:1; transform:translate(-50%,0); }

/* ring cards */
.cp-card { position:absolute; width:var(--cw); height:calc(var(--cw)*1.22); transform:translate(-50%,-50%); border:0; padding:0; border-radius:16px; overflow:hidden; cursor:pointer; background:#fff; z-index:2;
  box-shadow:0 0 0 3px #fff,0 10px 24px -10px rgba(0,0,0,.5); transition:width .42s var(--ease),height .42s var(--ease),box-shadow .3s,border-radius .3s; text-align:left; font:inherit; color:#fff; }
.cp-card img, .cp-card .cp-ph { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; display:block; background:#e9eef3; }
.cp-card .cp-ph { display:flex; align-items:center; justify-content:center; font-size:2rem; }
.cp-card::after { content:''; position:absolute; inset:0; background:linear-gradient(to top,rgba(0,0,0,.72),rgba(0,0,0,.05) 55%); pointer-events:none; }
.cp-info { position:absolute; left:0; right:0; bottom:0; padding:8px 9px 9px; z-index:1; }
.cp-name { font-weight:800; font-size:clamp(.62rem,calc(var(--st)*.0135),.88rem); line-height:1.15; text-shadow:0 1px 4px rgba(0,0,0,.6); }
.cp-more { max-height:0; opacity:0; overflow:hidden; transition:max-height .42s var(--ease),opacity .3s .05s; font-size:.72rem; line-height:1.35; }
.cp-more div { margin-top:3px; display:flex; align-items:center; gap:5px; } .cp-more .bi-star-fill { color:#FDB515; }
.cp-more b { display:inline-block; margin-top:6px; background:#EC1D23; color:#fff; padding:3px 9px; border-radius:999px; font-size:.66rem; }
.cp-card:hover, .cp-card:focus-visible, .cp-card.open { width:calc(var(--cw)*1.75); height:calc(var(--cw)*2.1); z-index:20; box-shadow:0 0 0 3px #fff,0 0 0 6px var(--cpc,#EC1D23),0 26px 44px -14px rgba(0,0,0,.6); outline:none; }
.cp-card:hover .cp-more, .cp-card:focus-visible .cp-more, .cp-card.open .cp-more { max-height:120px; opacity:1; }
.cp-card.cp-near { box-shadow:0 0 0 3px #fff,0 0 0 6px var(--cpc,#FDB515),0 0 26px 6px rgba(253,181,21,.55); transform:translate(-50%,-50%) scale(1.08); z-index:12; }
.cp-card.cp-win { animation:cpWin .9s var(--ease) both; z-index:30; }
@keyframes cpWin { 0% { transform:translate(-50%,-50%) scale(1); } 40% { transform:translate(-50%,-50%) scale(1.3) rotate(-3deg); } 100% { transform:translate(-50%,-50%) scale(1.18); } }

.cp-banner { margin:6px auto 0; min-height:34px; display:inline-flex; align-items:center; gap:8px; background:#fff; color:#222; font-weight:800; padding:8px 18px; border-radius:999px; box-shadow:0 8px 22px -10px rgba(0,0,0,.4); border:2px solid var(--cpc,#FDB515); opacity:0; transform:translateY(8px); transition:opacity .3s,transform .3s; font-size:.9rem; }
.cp-banner.on { opacity:1; transform:none; }
.cp-tip { text-align:center; margin:10px 0 0; font-size:.82rem; color:var(--mist); }
.cp-conf { position:absolute; inset:-8%; width:116%; height:116%; pointer-events:none; z-index:40; }
.spots-slider.cp-off { display:none; }

@media (max-width:640px) {
  .cp-stage { --st:min(96vw,520px); --cw:clamp(52px,calc(var(--st)*.165),90px); }
  .cp-card { border-radius:12px; } .cp-info { padding:5px 6px 6px; }
  .cp-card:hover, .cp-card:focus-visible, .cp-card.open { width:calc(var(--cw)*1.9); height:calc(var(--cw)*2.3); }
}
@media (prefers-reduced-motion:reduce) { .cp-ring-bg::before { animation:none; } }


/* titles left & right of the compass */
.cp-layout { display:grid; grid-template-columns:minmax(200px,1fr) auto minmax(200px,1fr); align-items:center; gap:clamp(12px,2.5vw,48px); max-width:1600px; margin:0 auto; padding:0 clamp(16px,3vw,56px); text-align:left; }
.cp-side { min-width:0; }
.cp-side .section-eyebrow, .cp-side h2, .cp-side .section-lede { text-align:left; margin-left:0; margin-right:0; max-width:none; }
.cp-sl { justify-self:end; max-width:360px; } .cp-sr { justify-self:start; max-width:360px; }
.cp-sl h2 { font-size:clamp(1.8rem,3.2vw,3rem); line-height:1.1; }
.cp-sr .section-lede { font-size:clamp(.95rem,1.25vw,1.12rem); line-height:1.65; }
.cp-banner { margin:18px 0 0; }
.cp-tip { text-align:left; margin:16px 0 0; }
.cp-wrap { margin:0; }
.cp-card .cp-name { font-size:clamp(.66rem,calc(var(--st)*.0155),.95rem); }
@media (max-width:1100px) {
  .cp-layout { grid-template-columns:1fr; gap:6px; text-align:center; }
  .cp-sl, .cp-sr { justify-self:center; max-width:640px; text-align:center; }
  .cp-side .section-eyebrow, .cp-side h2, .cp-side .section-lede, .cp-tip { text-align:center; }
  .cp-sl { order:1; } .cp-sr { order:2; } .cp-wrap { order:3; }
  .cp-stage { --st:min(96vw,calc(100svh - 80px),640px); }
}
@media (max-width:700px) { .cp-stage { --st:min(96vw,520px); } .cp-card .cp-name { font-size:.6rem; } }

.cp-banner:not(.on) { display:none; }

/* fit under the fixed header, balance the two sides */
.cp-stage { margin:calc(var(--st)*.06) auto; }
.cp-sl, .cp-sr { width:100%; max-width:340px; }
.cp-sl h2 { font-size:clamp(1.55rem,2.5vw,2.4rem) !important; line-height:1.12; }
.cp-sr { position:relative; }
.cp-sr::before { content:''; display:block; width:28px; height:3px; background:#EC1D23; margin-bottom:14px; }
.cp-sr .section-lede { font-size:clamp(1.05rem,1.5vw,1.3rem) !important; font-weight:600; line-height:1.55; text-shadow:0 2px 10px rgba(0,0,0,.35); margin:0; }
.cp-tip { background:rgba(255,255,255,.92); color:#222 !important; border-left:4px solid #FDB515; border-radius:12px; padding:10px 14px; font-size:.84rem; line-height:1.5; box-shadow:0 10px 24px -14px rgba(0,0,0,.5); text-shadow:none; }
.cp-banner { box-shadow:0 10px 24px -12px rgba(0,0,0,.5); }
@media (max-width:1100px) { .cp-sr::before { margin-left:auto; margin-right:auto; } .cp-stage { margin:calc(var(--st)*.04) auto; } }

/* right column mirrors the left: same label style, heading-weight text, no white card */
.cp-sr::before { display:none; }
.cp-sr .section-eyebrow { margin-bottom:10px; }
.cp-sr .section-lede { font-size:clamp(1.3rem,2.2vw,2rem) !important; font-weight:800 !important; line-height:1.2 !important; letter-spacing:-.01em; color:inherit; text-shadow:0 2px 14px rgba(0,0,0,.4); }
.cp-tip { background:none !important; border:0 !important; box-shadow:none !important; border-radius:0 !important; padding:0 !important; margin:14px 0 0 !important; color:inherit !important; font-weight:600; font-size:.95rem !important; line-height:1.55; opacity:.92; text-shadow:0 2px 10px rgba(0,0,0,.45); }
@media (max-width:1100px) { .cp-sr .section-eyebrow { justify-content:center; } }

/* separator band + app section */
.sep-band { background:#fff; position:relative; padding:46px 6vw 44px; text-align:center; }
.sep-band::before { content:''; position:absolute; left:0; right:0; top:0; height:6px; background:linear-gradient(90deg,#EC1D23 0 25%,#FDB515 0 50%,#36B449 0 75%,#28A9E2 0 100%); }
.sep-in { max-width:760px; margin:0 auto; }
.sep-eyebrow { font-weight:800; font-size:1rem; color:#28A9E2; margin-bottom:4px; }
.sep-band h3 { font-family:var(--font-title); font-size:clamp(1.6rem,3.2vw,2.4rem); font-weight:800; color:#222; margin:0 0 10px; line-height:1.15; }
.sep-band p { color:#5f6368; margin:0 0 20px; font-size:1.02rem; }
.sep-btn { display:inline-flex; align-items:center; gap:8px; background:#EC1D23; color:#fff; font-weight:800; padding:12px 26px; border-radius:999px; text-decoration:none; box-shadow:0 12px 24px -12px rgba(236,29,35,.7); transition:transform .25s var(--ease), box-shadow .25s; }
.sep-btn:hover { transform:translateY(-3px); box-shadow:0 18px 30px -12px rgba(236,29,35,.75); color:#fff; }
.stack-wrap:has(#get-app) { background:#fff; padding:20px 0 56px; height:auto !important; }
.stack-wrap:has(#get-app .app-band-card-bg, #get-app .app-band-card-bg-video) > .hero-sticky-media { display:none !important; }
.stack-wrap:has(#get-app) .stack-panel { background:transparent !important; }
.stack-wrap:has(#get-app) .app-band { margin:0 auto; width:min(1180px,calc(100% - 12vw)); box-shadow:0 30px 60px -30px rgba(0,0,0,.45); }
@media (max-width:700px) { .stack-wrap:has(#get-app) { padding:36px 0 44px; } .stack-wrap:has(#get-app) .app-band { width:calc(100% - 32px); } }


/* ═══ HIGHLIGHTS — TRAVEL SCRAPBOOK ═══ */
.carousel-wrap.sb-off, .carousel-dots.sb-off { display:none !important; }
.sb-wrap { max-width:1180px; margin:6px auto 0; padding:0 4px; text-align:center; }
.sb-bar { display:flex; align-items:center; justify-content:center; gap:12px; flex-wrap:wrap; margin:0 0 18px; }
.sb-hint { font-weight:700; font-size:.86rem; color:#5f6368; }
.sb-shuffle { display:inline-flex; align-items:center; gap:8px; border:0; cursor:pointer; background:#FDB515; color:#222; font-weight:800; padding:9px 18px; border-radius:999px; box-shadow:0 10px 20px -10px rgba(253,181,21,.9); transition:transform .25s var(--ease), box-shadow .25s; font-size:.88rem; }
.sb-shuffle:hover { transform:translateY(-2px) rotate(-2deg); } .sb-shuffle i { transition:transform .5s var(--ease); } .sb-shuffle:hover i { transform:rotate(180deg); }
.sb-board { position:relative; display:flex; flex-wrap:wrap; justify-content:center; gap:22px 18px; padding:22px 10px 26px; }
.sb-card { --w:clamp(140px,15.5vw,200px); --x:0px; --y:0px; --r:0deg; position:relative; width:var(--w); padding:10px 10px 0; background:#fff; border-radius:6px; text-align:left; cursor:pointer; user-select:none; -webkit-user-select:none; touch-action:pan-y;
  box-shadow:0 14px 28px -14px rgba(0,0,0,.55), 0 0 0 1px rgba(0,0,0,.06); transform:translate(var(--x),var(--y)) rotate(var(--r)); transition:transform .45s var(--ease), box-shadow .3s; z-index:1; margin-top:var(--m,0); }
.sb-card::before { content:''; position:absolute; top:-13px; left:50%; width:84px; height:26px; margin-left:-42px; background:var(--tape,#EC1D23); opacity:.85; transform:rotate(var(--tr,-4deg)); clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%); box-shadow:0 2px 3px rgba(0,0,0,.15); z-index:2; }
.sb-card:hover { transform:translate(var(--x),var(--y)) rotate(0deg) scale(1.07); box-shadow:0 26px 40px -16px rgba(0,0,0,.6),0 0 0 1px rgba(0,0,0,.06); z-index:30; }
.sb-card.drag { transition:box-shadow .2s; cursor:grabbing; transform:translate(var(--x),var(--y)) rotate(0deg) scale(1.1); z-index:60; box-shadow:0 34px 50px -18px rgba(0,0,0,.65); }
.sb-photo { position:relative; aspect-ratio:1/1; background:#e9eef3; overflow:hidden; border-radius:2px; pointer-events:none; }
.sb-photo img, .sb-photo video { width:100%; height:100%; object-fit:cover; display:block; }
.sb-ph { display:flex; align-items:center; justify-content:center; height:100%; font-size:2.2rem; color:#9aa5b1; }
.sb-play { position:absolute; right:8px; bottom:8px; width:34px; height:34px; border-radius:50%; background:rgba(236,29,35,.95); color:#fff; display:flex; align-items:center; justify-content:center; box-shadow:0 4px 10px rgba(0,0,0,.4); }
.sb-cap { padding:10px 2px 12px; font-family:var(--font-title); font-weight:800; font-size:clamp(.82rem,1.15vw,1rem); line-height:1.2; color:#222; min-height:2.6em; display:flex; align-items:center; pointer-events:none; }
.sb-card.pop { animation:sbPop .7s var(--ease) both; animation-delay:var(--d,0s); }
@keyframes sbPop { from { opacity:0; transform:translate(var(--x),calc(var(--y) + 40px)) rotate(calc(var(--r) * 3)) scale(.6); } to { opacity:1; transform:translate(var(--x),var(--y)) rotate(var(--r)) scale(1); } }
@keyframes sbFloat { 50% { transform:translateY(-10px) rotate(8deg); } }
/* big viewer */
.sb-lb { position:fixed; inset:0; z-index:5000; display:none; align-items:center; justify-content:center; background:rgba(20,20,20,.78); padding:24px; }
.sb-lb.show { display:flex; animation:sbFade .25s ease; } @keyframes sbFade { from { opacity:0; } }
.sb-lb-card { position:relative; background:#fff; padding:14px 14px 18px; border-radius:8px; max-width:min(92vw,880px); box-shadow:0 40px 80px -30px rgba(0,0,0,.8); transform:rotate(-1.2deg); animation:sbZoom .45s var(--ease); }
@keyframes sbZoom { from { transform:rotate(-6deg) scale(.7); opacity:0; } }
.sb-lb-card::before { content:''; position:absolute; top:-14px; left:50%; width:110px; height:30px; margin-left:-55px; background:#FDB515; opacity:.9; transform:rotate(3deg); clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%); }
.sb-lb-img { display:block; max-width:100%; max-height:68vh; margin:0 auto; border-radius:2px; }
.sb-lb-t { font-family:var(--font-title); font-weight:800; font-size:1.25rem; color:#222; margin:14px 4px 4px; } .sb-lb-d { color:#5f6368; margin:0 4px; line-height:1.55; font-size:.95rem; }
.sb-lb-x, .sb-lb-n { position:absolute; border:0; cursor:pointer; background:#EC1D23; color:#fff; width:42px; height:42px; border-radius:50%; font-size:1.1rem; display:flex; align-items:center; justify-content:center; box-shadow:0 8px 18px -6px rgba(0,0,0,.6); }
.sb-lb-x { top:-16px; right:-16px; } .sb-lb-n.p { left:-20px; top:45%; } .sb-lb-n.nx { right:-20px; top:45%; }
@media (max-width:700px) { .sb-board { gap:22px 12px; } .sb-card { --w:calc(50% - 14px); } .sb-lb-n.p { left:-8px; } .sb-lb-n.nx { right:-8px; } .sb-lb-x { right:-6px; } }


.sb-sticker { position:absolute; pointer-events:none; z-index:0; --x:0px; --y:0px; transform:translate(var(--x),var(--y)); filter:drop-shadow(0 4px 4px rgba(0,0,0,.25)); }
.sb-sticker span { display:block; animation:sbFloat 5s ease-in-out infinite; }
.sb-card.moving { transition:box-shadow .3s; }

/* bigger play area so the cards have room to fly around */
.sb-wrap { max-width:1320px; }
.sb-board { padding:64px 48px 76px; min-height:clamp(600px,82vh,820px); align-content:center; border:2px dashed rgba(34,34,34,.1); border-radius:32px; background:radial-gradient(circle at 20% 15%,rgba(253,181,21,.06),transparent 45%),radial-gradient(circle at 85% 85%,rgba(40,169,226,.06),transparent 45%); }
@media (max-width:700px) { .sb-board { padding:40px 10px 48px; min-height:0; border-radius:22px; } }

/* keep the section compact: smaller polaroids leave free room inside the same height */
.sb-card { --w:clamp(118px,12.5vw,166px); }
.sb-board { padding:34px 40px 40px; min-height:clamp(440px,64vh,560px); gap:18px 26px; }
.sb-cap { padding:8px 2px 9px; min-height:2.4em; font-size:clamp(.74rem,.95vw,.9rem); }
@media (max-width:700px) { .sb-card { --w:calc(50% - 14px); } .sb-board { padding:34px 10px 40px; min-height:0; } }

.sb-secret { cursor:pointer; user-select:none; -webkit-user-select:none; -webkit-tap-highlight-color:transparent; }
.sb-secret.sb-jig { animation:sbJig .5s ease; }
@keyframes sbJig { 20% { transform:rotate(-1.6deg) scale(1.02); } 45% { transform:rotate(1.4deg) scale(1.02); } 70% { transform:rotate(-.6deg); } }

/* no hint/button row now; narrower + shorter so the title and the board fit one screen */
.sb-wrap { max-width:1040px; margin-top:14px; }
.sb-board { padding:28px 32px 32px; min-height:clamp(380px,calc(100svh - 330px),520px); }
.sb-card { --w:clamp(112px,11.5vw,150px); }
#highlights.section, .stack-panel #highlights { scroll-margin-top:84px; }
@media (max-width:700px) { .sb-wrap { max-width:none; } .sb-board { padding:30px 8px 36px; min-height:0; } }

/* Highlights title on one line; only the red last word is the secret shuffle */
.sb-secret { display:inline-block; }
@media (min-width:701px) { #highlights > h2 { max-width:none !important; white-space:nowrap; font-size:clamp(1.6rem,3.3vw,2.5rem); } }


/* ═══ DETAILS WINDOW — POSTCARD ═══ */
.om-modal-card { --kc:#EC1D23; background:#fffaf0 repeating-linear-gradient(0deg,rgba(0,0,0,.018) 0 1px,transparent 1px 28px); border-radius:18px; padding:0; box-shadow:0 40px 90px -24px rgba(0,0,0,.65); }
.om-modal.show .om-modal-card { animation:pcIn .55s var(--ease); }
@keyframes pcIn { from { opacity:0; transform:rotate(-3deg) translateY(30px) scale(.92); } }
.om-modal-card[data-kind="service"] { --kc:#28A9E2; } .om-modal-card[data-kind="product"] { --kc:#36B449; } .om-modal-card[data-kind="spot"] { --kc:#EC1D23; }
/* airmail border */
.om-modal-card::before { content:''; position:absolute; inset:0; border-radius:18px; padding:9px; pointer-events:none; z-index:7;
  background:repeating-linear-gradient(-45deg,#EC1D23 0 14px,#fff 14px 26px,#28A9E2 26px 40px,#fff 40px 52px);
  -webkit-mask:linear-gradient(#000 0 0) content-box,linear-gradient(#000 0 0); -webkit-mask-composite:xor; mask:linear-gradient(#000 0 0) content-box exclude,linear-gradient(#000 0 0); }
.om-modal-close { top:20px; right:20px; z-index:9; background:var(--kc); color:#fff; box-shadow:0 8px 16px -6px rgba(0,0,0,.5); transition:transform .3s var(--ease); }
.om-modal-close:hover { background:#222; transform:rotate(90deg) scale(1.08); }

/* photos = taped polaroids */
.om-m-gal { background:transparent; padding:30px 12px 18px 30px; gap:14px; }
.om-m-stage { flex:1; background:#fff; padding:12px 12px 42px; border-radius:4px; box-shadow:0 18px 30px -16px rgba(0,0,0,.55),0 0 0 1px rgba(0,0,0,.06); transform:rotate(-1.4deg); overflow:visible; }
.om-m-stage::before { content:''; position:absolute; top:-14px; left:50%; width:104px; height:28px; margin-left:-52px; background:var(--kc); opacity:.85; transform:rotate(3deg); clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%); z-index:6; box-shadow:0 2px 3px rgba(0,0,0,.2); }
.om-m-track { border-radius:2px; overflow:hidden; box-shadow:inset 0 0 0 1px rgba(0,0,0,.08); }
.om-m-stage .om-m-track { height:100%; width:100%; }
.om-m-arrow { background:#fff; color:var(--kc); } .om-m-arrow:hover { background:var(--kc); color:#fff; }
.om-m-arrow.prev { left:22px; } .om-m-arrow.next { right:22px; }
.om-m-count { left:22px; bottom:52px; background:rgba(0,0,0,.55); } .om-m-hint { right:22px; bottom:52px; }
.om-m-thumbs { background:transparent; padding:8px 6px 4px; gap:12px; }
.om-m-thumbs button { flex:0 0 58px; height:58px; border:3px solid #fff; border-radius:3px; box-shadow:0 8px 14px -8px rgba(0,0,0,.6); opacity:1; transform:rotate(-3deg); transition:transform .25s var(--ease),box-shadow .25s; }
.om-m-thumbs button:nth-child(even) { transform:rotate(3deg); } .om-m-thumbs button:hover { transform:rotate(0) scale(1.1); }
.om-m-thumbs button.on { border-color:var(--kc); transform:rotate(0) scale(1.12); box-shadow:0 10px 18px -8px var(--kc); }

/* postcard text side */
.om-m-info { position:relative; padding:34px 34px 26px 28px; border-left:2px dashed rgba(34,34,34,.2); gap:12px; }
.om-m-info::before { content:'OPOL\A•  PH  •'; white-space:pre; position:absolute; top:22px; right:128px; width:76px; height:76px; border:2px solid rgba(40,169,226,.5); border-radius:50%; display:flex; align-items:center; justify-content:center; text-align:center; font-weight:800; font-size:.62rem; letter-spacing:.14em; line-height:1.5; color:rgba(40,169,226,.65); transform:rotate(-12deg); pointer-events:none; }
.om-m-info::after { content:''; position:absolute; top:46px; right:96px; width:94px; height:16px; background:repeating-linear-gradient(0deg,transparent 0 3px,rgba(40,169,226,.45) 3px 4px); transform:rotate(-12deg); pointer-events:none; opacity:.8; }
.om-m-info .om-d-badge { position:absolute; top:22px; right:68px; align-self:auto; width:74px; padding:10px 4px 7px; text-align:center; background:#fff !important; color:var(--kc) !important; border:2px dashed var(--kc); border-radius:4px; font-size:.58rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; line-height:1.15; transform:rotate(5deg); box-shadow:0 6px 12px -8px rgba(0,0,0,.5); }
.om-m-info .om-d-badge::before { content:'📍'; display:block; font-size:1.5rem; margin-bottom:3px; line-height:1; }
.om-modal-card[data-kind="service"] .om-d-badge::before { content:'🧭'; } .om-modal-card[data-kind="product"] .om-d-badge::before { content:'🛍️'; }
.om-m-name { font-size:clamp(1.5rem,2.4vw,2.1rem); line-height:1.1; padding-right:168px; margin-top:8px; }
.om-m-name::after { content:''; display:block; width:56px; height:4px; background:var(--kc); border-radius:2px; margin-top:10px; }
.om-m-rating { color:#222; font-weight:700; } .om-m-rating .bi-star-fill, .om-m-rating .bi-star-half { color:#FDB515; }
.om-m-meta { flex-direction:row; flex-wrap:wrap; gap:8px; }
.om-m-meta .row { background:#fff; border:1.5px solid rgba(34,34,34,.1); border-radius:999px; padding:6px 13px; font-size:.8rem; font-weight:600; box-shadow:0 6px 12px -10px rgba(0,0,0,.5); align-items:center; }
.om-m-meta .row i { color:var(--kc); margin-top:0; }
.om-m-desc::before { content:'Dear traveler,'; display:block; font-family:var(--font-title); color:var(--kc); font-size:1.05rem; margin-bottom:4px; }
.om-m-desc { color:#4b4f55; font-size:.92rem; }
.om-m-reviews h4 { color:#222 !important; }
.om-m-reviews .om-rv { position:relative; background:#fff; border:0; border-radius:16px 16px 16px 4px; padding:10px 14px 12px; margin:12px 0 0 8px; box-shadow:0 10px 18px -14px rgba(0,0,0,.55); }
.om-m-reviews .om-rv::after { content:''; position:absolute; left:-7px; bottom:0; border:7px solid transparent; border-right-color:#fff; border-bottom-color:#fff; border-left:0; border-top:0; }
.om-m-reviews .om-rv:nth-of-type(even) { background:#fff7e0; } .om-m-reviews .om-rv:nth-of-type(even)::after { border-right-color:#fff7e0; border-bottom-color:#fff7e0; }
.om-m-actions .btn-primary { background:var(--kc); border-radius:999px; font-weight:800; padding:13px 20px; box-shadow:0 14px 24px -12px var(--kc); transition:transform .25s var(--ease); }
.om-m-actions .btn-primary:hover { transform:translateY(-3px); }
.om-m-actions .btn-primary i { display:none; }
.om-m-actions .btn-primary::before { content:'🧭'; display:inline-block; margin-right:8px; transition:transform .9s var(--ease); }
.om-m-actions .btn-primary:hover::before { transform:rotate(360deg); }

@media (max-width:820px) {
  .om-modal-card { border-radius:0; }
  .om-modal-card::before { border-radius:0; padding:7px; }
  .om-m-gal { padding:22px 18px 6px; } .om-m-stage { padding:8px 8px 30px; }
  .om-m-arrow.prev { left:14px; } .om-m-arrow.next { right:14px; } .om-m-count { left:14px; bottom:38px; } .om-m-hint { right:14px; bottom:38px; }
  .om-m-info { border-left:0; border-top:2px dashed rgba(34,34,34,.2); padding:24px 18px 22px; }
  .om-m-info::before, .om-m-info::after { display:none; }
  .om-m-info .om-d-badge { top:14px; right:14px; width:64px; }
  .om-m-name { padding-right:76px; }
}


/* ═══ VIDEO PLAYER — TAPED POLAROID ═══ */
.video-lightbox { padding:3vh 3vw; }
.video-lightbox-inner { --vc:#EC1D23; position:relative; width:min(92vw,900px,calc((100vh - 190px) * 16 / 9)); max-width:none; aspect-ratio:auto; background:#fff; border:0; border-radius:6px; padding:14px 14px 70px; overflow:visible; transform:rotate(-1deg); box-shadow:0 44px 90px -30px rgba(0,0,0,.85); }
.video-lightbox.open .video-lightbox-inner { animation:vlIn .55s var(--ease); }
@keyframes vlIn { from { opacity:0; transform:rotate(-6deg) translateY(40px) scale(.85); } }
.video-lightbox-inner::before { content:''; position:absolute; top:-15px; left:50%; width:120px; height:30px; margin-left:-60px; background:var(--vc); opacity:.88; transform:rotate(2.5deg); clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%); box-shadow:0 2px 3px rgba(0,0,0,.2); z-index:3; }
#videoLightboxFrame { position:relative; width:100%; aspect-ratio:16/9; background:#000; border-radius:3px; overflow:hidden; }
#videoLightboxFrame iframe, #videoLightboxFrame video { width:100%; height:100%; border:0; display:block; }
.video-lightbox-close { top:-18px; right:-18px; width:44px; height:44px; padding:0; border-radius:50%; background:var(--vc); color:#fff !important; font-size:1.15rem; display:flex; align-items:center; justify-content:center; z-index:5; box-shadow:0 10px 20px -6px rgba(0,0,0,.6); transition:transform .3s var(--ease), background .2s; }
.video-lightbox-close:hover { background:#222; transform:rotate(90deg) scale(1.08); color:#fff; }
.vl-cap { position:absolute; left:22px; right:130px; bottom:14px; font-family:var(--font-title); font-weight:800; font-size:clamp(1rem,2.2vw,1.45rem); line-height:1.15; color:#222; display:flex; align-items:center; min-height:44px; }
.vl-stamp { position:absolute; right:20px; bottom:12px; width:76px; padding:6px 4px 5px; text-align:center; border:2px dashed var(--vc); border-radius:4px; color:var(--vc); font-weight:800; font-size:.56rem; letter-spacing:.08em; text-transform:uppercase; line-height:1.1; transform:rotate(5deg); background:#fff; }
.vl-stamp::before { content:'🎬'; display:block; font-size:1.2rem; margin-bottom:2px; }
@media (max-width:700px) { .video-lightbox-inner { width:94vw; padding:10px 10px 62px; } .vl-cap { right:100px; left:16px; font-size:.95rem; } .vl-stamp { width:60px; right:12px; } .video-lightbox-close { top:-14px; right:-8px; } }


/* ═══ HOME TITLE — WAVY LETTERS ═══ */
.hero h1 .hw { display:inline-block; white-space:nowrap; }
.hero h1 .hc { display:inline-block; will-change:transform; transition:transform .45s cubic-bezier(.34,1.56,.64,1), color .3s, text-shadow .3s; }
.hero h1 .hc.hot { color:var(--hc) !important; text-shadow:0 6px 14px rgba(0,0,0,.28); transition-duration:.12s, .12s, .12s; }
.hero h1.hw-ready .hc.intro { animation:hcWave .9s cubic-bezier(.34,1.56,.64,1) both; animation-delay:var(--hd,0s); }
@keyframes hcWave { 0% { transform:translateY(0); } 35% { transform:translateY(-.32em) scale(1.12); } 100% { transform:translateY(0); } }


/* ═══ BUTTONS — shine sweep + soft glow (no movement) ═══ */
.hero-actions .btn-primary, .hero-actions .btn-ghost, .sep-btn, .news-btn { position:relative; overflow:hidden; isolation:isolate; --mx:0px; --my:0px; --hy:0px; --hs:1;
  transform:translate(var(--mx),var(--my)) translateY(var(--hy)) scale(var(--hs)); transition:transform .35s cubic-bezier(.34,1.56,.64,1), box-shadow .3s, background .3s, color .3s; }
.hero-actions .btn-primary::after, .hero-actions .btn-ghost::after, .sep-btn::after, .news-btn::after { content:''; position:absolute; top:0; bottom:0; left:-70%; width:50%; z-index:-1; pointer-events:none; background:linear-gradient(105deg,transparent,rgba(255,255,255,.55),transparent); transform:skewX(-20deg); }
.hero-actions .btn-primary:hover::after, .hero-actions .btn-ghost:hover::after, .sep-btn:hover::after, .news-btn:hover::after { animation:btnShine .75s ease; }
@keyframes btnShine { to { left:130%; } }
.hero-actions .btn-primary:hover { box-shadow:0 18px 32px -12px rgba(236,29,35,.75), 0 0 0 4px rgba(236,29,35,.18); }
.hero-actions .btn-ghost:hover { background:rgba(255,255,255,.28); box-shadow:0 18px 32px -14px rgba(0,0,0,.55), 0 0 0 4px rgba(253,181,21,.35); }

.sep-btn:hover { transform:none; }


/* ═══ HOVER — "Opol at a glance" tiles + News ═══ */
.glance .stat-item { --sc:#EC1D23; position:relative; padding:12px 18px 12px 20px; border-radius:0 16px 16px 0; overflow:hidden; isolation:isolate; cursor:default; transition:box-shadow .35s; }
.glance .stat-item:nth-child(2) { --sc:#28A9E2; } .glance .stat-item:nth-child(3) { --sc:#FDB515; } .glance .stat-item:nth-child(4) { --sc:#36B449; }
.glance .stat-item::before { content:''; position:absolute; inset:0; z-index:-1; background:linear-gradient(90deg,color-mix(in srgb,var(--sc) 22%,#fff),color-mix(in srgb,var(--sc) 6%,#fff)); transform:scaleX(0); transform-origin:left; transition:transform .5s var(--ease); }
.glance .stat-item::after { content:''; position:absolute; left:0; top:0; bottom:0; width:0; background:var(--sc); transition:width .35s var(--ease); z-index:-1; }
.glance .stat-item:hover::before { transform:scaleX(1); } .glance .stat-item:hover::after { width:8px; }
.glance .stat-item:hover { box-shadow:0 18px 30px -22px var(--sc); }
.glance .stat-val { display:inline-block; transform-origin:left bottom; transition:transform .4s cubic-bezier(.34,1.56,.64,1), color .3s; }
.glance .stat-item:hover .stat-val { transform:scale(1.1); color:var(--sc); }
.glance .stat-lbl { transition:color .3s, letter-spacing .35s; } .glance .stat-item:hover .stat-lbl { color:#222; letter-spacing:.02em; }

.news-img { position:relative; overflow:hidden; transition:box-shadow .35s; }
.news-img::after { content:'\2192'; position:absolute; right:14px; bottom:14px; width:44px; height:44px; border-radius:50%; background:#EC1D23; color:#fff; font-size:1.3rem; font-weight:800; display:flex; align-items:center; justify-content:center; opacity:0; transform:scale(.4) rotate(-45deg); transition:opacity .25s, transform .45s cubic-bezier(.34,1.56,.64,1); box-shadow:0 10px 18px -6px rgba(0,0,0,.5); }
.news-feat:hover .news-img::after, .news-card:hover .news-img::after, .news-img:hover::after { opacity:1; transform:scale(1) rotate(0); }
.news-feat:hover .news-img { box-shadow:0 0 0 5px rgba(236,29,35,.16), 0 26px 46px -26px rgba(0,0,0,.55); }
.news-card:hover .news-img { transform:none !important; box-shadow:0 0 0 4px var(--nc,#28A9E2), 0 18px 30px -20px rgba(0,0,0,.5); }
.news-grid .news-card:nth-child(4n+1) { --nc:#EC1D23; } .news-grid .news-card:nth-child(4n+2) { --nc:#FDB515; } .news-grid .news-card:nth-child(4n+3) { --nc:#36B449; } .news-grid .news-card:nth-child(4n+4) { --nc:#28A9E2; }
.news-card h4, .news-feat h3 a { background:linear-gradient(currentColor,currentColor) 0 100%/0 3px no-repeat; transition:background-size .45s var(--ease), color .3s; padding-bottom:2px; }
.news-card:hover h4, .news-feat:hover h3 a { background-size:100% 3px; }
.news-card:hover h4 { color:var(--nc,#28A9E2); } .news-feat:hover h3 a { color:#EC1D23; }
.news-tag { transition:letter-spacing .35s; } .news-feat:hover .news-tag { letter-spacing:.1em; }
.news-btn, .news-all { position:relative; overflow:hidden; transition:box-shadow .3s, background .3s; }
.news-all::after { content:''; position:absolute; top:0; bottom:0; left:-70%; width:50%; pointer-events:none; background:linear-gradient(105deg,transparent,rgba(255,255,255,.55),transparent); transform:skewX(-20deg); }
.news-all:hover::after { animation:btnShine .75s ease; }
.news-btn:hover, .news-all:hover { transform:none !important; }
.news-btn:hover { box-shadow:0 14px 26px -12px rgba(236,29,35,.7), 0 0 0 4px rgba(236,29,35,.16); } .news-all:hover { box-shadow:0 14px 26px -12px rgba(40,169,226,.7), 0 0 0 4px rgba(40,169,226,.18); }

/* news image slow zoom */
.news-img::before { content:''; position:absolute; inset:0; background:inherit; border-radius:inherit; transform:scale(1); transition:transform .9s cubic-bezier(.2,.7,.2,1); z-index:0; }
.news-feat:hover .news-img::before, .news-card:hover .news-img::before, .news-img:hover::before { transform:scale(1.08); }
.news-img::after { z-index:1; }


/* ═══ BARANGAY MAP — pins drop in, title letters rise, picked barangay grows ═══ */
.bm-p { transition:fill .18s, transform .45s cubic-bezier(.34,1.56,.64,1), filter .3s; transform-box:fill-box; transform-origin:center; }
.bm-p:hover { transform:scale(1.03); }
.bm-p.picked, .bm-p.sel { transform:scale(1.07); fill:#e8684f; stroke:#4f1612; stroke-width:2.4; filter:drop-shadow(0 10px 14px rgba(40,8,6,.55)); }
.bm-flag { pointer-events:none; }
/* popup design */
.bm-pop-card { background:#fffdf8 !important; border-radius:20px !important; animation:bmCardIn .75s cubic-bezier(.34,1.4,.5,1) both !important; max-height:94vh; }
.bm-pop-card::before { content:''; position:absolute; left:0; right:0; top:0; height:9px; border-radius:20px 20px 0 0; background:linear-gradient(90deg,#EC1D23 0 25%,#FDB515 25% 50%,#36B449 50% 75%,#28A9E2 75%); z-index:2; }
.bm-pop-card::after { content:''; position:absolute; inset:14px 10px 10px; border:2px dashed rgba(236,29,35,.22); border-radius:14px; pointer-events:none; z-index:2; }
@keyframes bmCardIn { 0%{opacity:0;transform:translateY(-70px) rotate(-5deg) scale(.88)} 100%{opacity:1;transform:none} }
.bm-pop-img { position:relative; margin:30px 28px 0; height:190px !important; border:7px solid #fff; border-radius:6px; box-shadow:0 14px 26px -12px rgba(0,0,0,.5); transform:rotate(-1.6deg); }
.bm-pop-img::after { content:''; position:absolute; top:-15px; left:50%; width:96px; height:26px; transform:translateX(-50%) rotate(2deg); background:rgba(253,181,21,.82); box-shadow:0 2px 5px rgba(0,0,0,.18); }
.bm-pop-eyebrow { align-self:flex-start; border:2px dashed #EC1D23; border-radius:8px; padding:2px 12px; transform:rotate(-3deg); font-size:.9rem !important; letter-spacing:.08em; background:#fff; }
.bm-pop-name { font-size:2.1rem !important; }
.bm-pop-body { padding:22px 30px 30px !important; }
.bm-go { box-shadow:0 12px 22px -12px rgba(236,29,35,.7); }
/* title */
.bm-text h2.bm-split .bw { display:inline-block; white-space:nowrap; }
.bm-text h2.bm-split .bc { display:inline-block; opacity:0; transform:translateY(.7em); }
.bm-text h2.bm-split.in .bc { animation:bcRise .7s calc(var(--i)*55ms) cubic-bezier(.34,1.56,.64,1) forwards; }
@keyframes bcRise { from{opacity:0;transform:translateY(.7em)} to{opacity:1;transform:none} }

.bm-pop { z-index:3000 !important; padding:12px !important; }
.bm-pop-card { max-height:calc(100vh - 24px) !important; max-height:calc(100svh - 24px) !important; overflow-y:auto !important; }
.bm-pop-img { height:clamp(110px,26vh,190px) !important; margin-top:26px !important; }
.bm-pop-body { padding:18px 28px 24px !important; gap:8px !important; }
.bm-pop-name { font-size:clamp(1.6rem,4.2vh,2.1rem) !important; }

.bm-mapcard.bm-fall, .bm-mapcard.bm-fall svg { overflow:visible !important; }

.bm-text h2.bm-split.rest .bc { animation:none; opacity:1; transform:none; transition:transform .4s cubic-bezier(.34,1.56,.64,1), color .2s, text-shadow .3s; cursor:default; }
.bm-text h2.bm-split.rest .bc:hover { transform:translateY(-.22em) scale(1.22) rotate(-6deg); color:#FDB515; text-shadow:0 .16em 0 rgba(0,0,0,.25); }
.bm-text h2.bm-split.rest .bc:nth-child(4n+2):hover { color:#28A9E2; transform:translateY(-.22em) scale(1.22) rotate(5deg); }
.bm-text h2.bm-split.rest .bc:nth-child(4n+3):hover { color:#36B449; }
.bm-text h2.bm-split.rest .bc:nth-child(4n):hover { color:#ff6a6f; transform:translateY(-.22em) scale(1.22) rotate(4deg); }


/* ═══ EVENTS — sunny festive bg, bunting, flip dates, countdown ═══ */
#panel2:not([style*="transparent"]), #panel4:not([style*="transparent"]) { background:#fff !important; }
#panel2 { justify-content:flex-start !important; }
#events { padding-top:118px !important; padding-bottom:24px !important; }
#eventsCarouselWrap, #eventsCarouselDots { display:none !important; }
#events .section-lede { margin-bottom:14px; }
.ev-bunting { position:absolute; left:0; right:0; top:62px; height:46px; pointer-events:none; z-index:3; }
.ev-bunting svg { position:absolute; inset:0; width:100%; height:100%; overflow:visible; }
.ev-bunting path { fill:none; stroke:#7a4a1c; stroke-width:2; vector-effect:non-scaling-stroke; }
.ev-flag { position:absolute; width:26px; height:30px; margin-left:-13px; transform-origin:50% 0; clip-path:polygon(0 0,100% 0,50% 100%); animation:evSwing 2.6s ease-in-out infinite alternate; }
@keyframes evSwing { from{transform:rotate(-12deg)} to{transform:rotate(12deg)} }
.ev-count { display:flex; align-items:center; flex-wrap:wrap; gap:10px 14px; margin:0 0 14px; padding:10px 16px; width:fit-content; max-width:100%; background:#fff; border-radius:16px; border:2px dashed rgba(236,29,35,.45); box-shadow:0 12px 22px -16px rgba(120,60,0,.5); }
.ev-count[hidden] { display:none; }
.ev-count-lbl { font-family:var(--font-title); font-weight:800; font-size:.7rem; letter-spacing:.1em; text-transform:uppercase; color:#fff; background:#EC1D23; border-radius:999px; padding:4px 11px; }
.ev-count.live .ev-count-lbl { background:#36B449; animation:evPulse 1.4s infinite; }
.ev-count b { font-size:.95rem; color:#222; max-width:34ch; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.ev-units { display:flex; gap:6px; }
.ev-units i { font-style:normal; display:flex; flex-direction:column; align-items:center; min-width:42px; padding:4px 6px; border-radius:9px; background:#222; color:#fff; font-size:.55rem; letter-spacing:.06em; text-transform:uppercase; line-height:1.1; }
.ev-units u { text-decoration:none; font-family:monospace; font-weight:800; font-size:1.05rem; color:#FDB515; }
@keyframes evPulse { 0%,100%{box-shadow:0 0 0 0 rgba(54,180,73,.6)} 50%{box-shadow:0 0 0 8px rgba(54,180,73,0)} }
.ev-tile { position:absolute; top:46px; left:12px; z-index:2; width:50px; border-radius:9px; overflow:hidden; background:#fff; text-align:center; box-shadow:0 8px 14px -6px rgba(0,0,0,.5); transform:perspective(320px) rotateX(-95deg); transform-origin:50% 0; opacity:0; pointer-events:none; }
.ev-in .ev-tile { animation:evFlip .8s calc(var(--k,0)*.14s + .1s) cubic-bezier(.3,1.5,.5,1) forwards; }
@keyframes evFlip { to{transform:perspective(320px) rotateX(0);opacity:1} }
.ev-mon { display:block; background:#EC1D23; color:#fff; font-family:var(--font-title); font-weight:800; font-size:.6rem; letter-spacing:.1em; padding:3px 0; text-transform:uppercase; }
.ev-day { display:block; font-family:var(--font-title); font-weight:800; font-size:1.4rem; line-height:1.25; color:#222; padding:2px 0 3px; }
.ev-in .ev-day { animation:evDay .55s calc(var(--k,0)*.14s + .7s) both; transform-origin:50% 0; }
@keyframes evDay { from{transform:perspective(200px) rotateX(90deg);opacity:0} to{transform:none;opacity:1} }
.ev-pill { position:absolute; top:106px; left:12px; z-index:2; padding:3px 9px; border-radius:999px; font-family:monospace; font-size:.58rem; font-weight:800; letter-spacing:.06em; text-transform:uppercase; color:#222; background:#FDB515; pointer-events:none; animation:evPulse2 1.5s infinite; }
.ev-pill.live { background:#36B449; color:#fff; }
@keyframes evPulse2 { 0%,100%{transform:scale(1)} 50%{transform:scale(1.1)} }
@media (max-width:760px) { #events { padding-top:108px !important; } .ev-count b { max-width:22ch; } }

/* poster wall */
.ev-grid { display:flex; flex-wrap:wrap; justify-content:flex-start; gap:22px 20px; padding:14px 2px 10px; }
.ev-card { position:relative; flex:0 0 auto; width:clamp(190px,19vw,240px); height:clamp(190px,30vh,280px); border-radius:6px; background:#7aa; border:6px solid #fff; box-shadow:0 18px 28px -16px rgba(120,60,0,.55); cursor:pointer; overflow:visible; transform:rotate(var(--tr,-1.5deg)); transition:transform .4s cubic-bezier(.34,1.56,.64,1), box-shadow .3s; }
.ev-card:nth-child(even) { --tr:1.6deg; } .ev-card:nth-child(3n) { --tr:-.6deg; }
.ev-card:hover { transform:rotate(0) translateY(-6px) scale(1.04); box-shadow:0 26px 36px -18px rgba(120,60,0,.6); z-index:4; }
.ev-card .ev-img { position:absolute; inset:0; overflow:hidden; background:linear-gradient(155deg,#e8684f,#8f2a24); display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,.8); font-size:2.6rem; }
.ev-card .ev-img img { width:100%; height:100%; object-fit:cover; display:block; transition:transform .8s cubic-bezier(.2,.7,.2,1); }
.ev-card:hover .ev-img img { transform:scale(1.08); }
.ev-card::before { content:''; position:absolute; top:-12px; left:50%; width:16px; height:16px; margin-left:-8px; border-radius:50%; background:radial-gradient(circle at 35% 30%,#ff8a8f,#EC1D23 60%,#9c0e14); box-shadow:0 5px 6px rgba(0,0,0,.35); z-index:5; }
.ev-card:nth-child(4n+2)::before { background:radial-gradient(circle at 35% 30%,#ffe08a,#FDB515 60%,#b9820a); } .ev-card:nth-child(4n+3)::before { background:radial-gradient(circle at 35% 30%,#9be8a8,#36B449 60%,#1f7a2e); } .ev-card:nth-child(4n)::before { background:radial-gradient(circle at 35% 30%,#a8e3ff,#28A9E2 60%,#14739e); }
.ev-card .event-card-badges { top:10px; left:10px; right:10px; }
.ev-card .ev-cap { position:absolute; left:0; right:0; bottom:0; padding:30px 12px 11px; background:linear-gradient(to top,rgba(20,8,4,.82),transparent); color:#fff; z-index:1; }
.ev-card .ev-cap b { display:block; font-family:var(--font-title); font-size:.95rem; line-height:1.2; }
.ev-card .ev-cap span { font-size:.72rem; opacity:.9; }
.ev-in .ev-card { animation:evPop .6s calc(var(--k,0)*.1s) cubic-bezier(.34,1.56,.64,1) backwards; }
@keyframes evPop { from{opacity:0;transform:translateY(-40px) rotate(-8deg)} }
@media (max-width:760px) { .ev-grid { justify-content:center; } .ev-card { width:calc((100% - 20px) / 2); height:220px; } .ev-grid { gap:22px 20px; } }
@media (max-width:380px) { .ev-card { height:200px; } }

/* QR hover — scanner brackets + sweeping scan line */
.app-qr-box { position:relative; overflow:hidden; transition:box-shadow .35s; }
.app-qr-box::before { content:''; position:absolute; inset:6px; pointer-events:none; opacity:0; transition:opacity .3s, inset .35s cubic-bezier(.34,1.56,.64,1);
  background:
   linear-gradient(#EC1D23,#EC1D23) top left/22px 4px, linear-gradient(#EC1D23,#EC1D23) top left/4px 22px,
   linear-gradient(#FDB515,#FDB515) top right/22px 4px, linear-gradient(#FDB515,#FDB515) top right/4px 22px,
   linear-gradient(#36B449,#36B449) bottom left/22px 4px, linear-gradient(#36B449,#36B449) bottom left/4px 22px,
   linear-gradient(#28A9E2,#28A9E2) bottom right/22px 4px, linear-gradient(#28A9E2,#28A9E2) bottom right/4px 22px;
  background-repeat:no-repeat; z-index:2; }
.app-qr-box::after { content:''; position:absolute; left:10px; right:10px; top:10px; height:4px; border-radius:4px; opacity:0; pointer-events:none; z-index:2;
  background:linear-gradient(90deg,transparent,#EC1D23,#FDB515,#36B449,#28A9E2,transparent); box-shadow:0 0 14px 3px rgba(236,29,35,.45); }
.app-qr-box:hover::before { opacity:1; inset:3px; }
.app-qr-box:hover::after { opacity:1; animation:qrScan 1.5s ease-in-out infinite; }
.app-qr-box:hover { box-shadow:0 0 0 3px rgba(236,29,35,.15), 0 22px 44px -16px rgba(0,0,0,.4); }
.app-qr-box img { transition:filter .3s; } .app-qr-box:hover img { filter:contrast(1.12); }
@keyframes qrScan { 0%{top:10px} 50%{top:calc(100% - 14px)} 100%{top:10px} }


/* ═══ EVENT DETAILS — festival ticket ═══ */
.events-modal { z-index:3000 !important; padding:12px !important; background:rgba(32,10,8,.7) !important; }
.events-modal-inner { --ty:272px; background:#fffdf8 !important; border:0 !important; border-radius:20px !important; max-width:600px !important; max-height:calc(100vh - 24px) !important; max-height:calc(100svh - 24px) !important; overflow-y:auto; position:relative; color:#222;
  animation:evmIn .7s cubic-bezier(.34,1.4,.5,1) both;
  -webkit-mask:radial-gradient(circle 13px at 0 var(--ty),#0000 97%,#000) 0 0/51% 100% no-repeat, radial-gradient(circle 13px at 100% var(--ty),#0000 97%,#000) 100% 0/51% 100% no-repeat; mask:radial-gradient(circle 13px at 0 var(--ty),#0000 97%,#000) 0 0/51% 100% no-repeat, radial-gradient(circle 13px at 100% var(--ty),#0000 97%,#000) 100% 0/51% 100% no-repeat; }
@keyframes evmIn { 0%{opacity:0;transform:translateY(-80px) rotate(-5deg) scale(.88)} 100%{opacity:1;transform:none} }
.events-modal-inner::before { content:''; position:sticky; display:block; top:0; height:9px; margin-bottom:-9px; z-index:6; background:linear-gradient(90deg,#EC1D23 0 25%,#FDB515 25% 50%,#36B449 50% 75%,#28A9E2 75%); }
#eventsModalBody { position:relative; }
#eventsModalBody::before { content:''; position:absolute; top:12px; left:50%; width:104px; height:26px; margin-left:-52px; transform:rotate(2deg); background:rgba(253,181,21,.85); box-shadow:0 2px 5px rgba(0,0,0,.2); z-index:5; }
.events-modal-photo-slider, .events-modal-photo-fallback { margin:30px 26px 0 !important; width:auto !important; height:220px !important; border:7px solid #fff; border-radius:6px; box-shadow:0 14px 26px -12px rgba(0,0,0,.5); transform:rotate(-1.2deg); }
.events-modal-photo-slider img, .events-modal-photo-track img { height:100% !important; }
.events-modal-photo-fallback { background:linear-gradient(155deg,#e8684f,#8f2a24) !important; color:#fff !important; }
.events-modal-close { top:14px !important; right:14px !important; z-index:7 !important; background:#fff !important; color:#222 !important; border:2px solid rgba(236,29,35,.4) !important; backdrop-filter:none !important; box-shadow:0 6px 12px -4px rgba(0,0,0,.4); }
.events-modal-close:hover { background:#EC1D23 !important; color:#fff !important; }
.events-modal-body { margin-top:22px; padding:24px 30px 30px !important; border-top:3px dashed rgba(236,29,35,.35); }
.events-modal-body::before { content:'ADMIT ONE  ★  WONDERFUL OPOL'; display:block; font-family:monospace; font-weight:800; font-size:.62rem; letter-spacing:.2em; color:#EC1D23; margin-bottom:12px; }
.events-modal-badges .event-badge { background:#fff !important; border:2px dashed currentColor !important; backdrop-filter:none; transform:rotate(-2deg); font-weight:800; }
.events-modal-badges .event-badge-type-event { color:#EC1D23 !important; } .events-modal-badges .event-badge-type-activity { color:#28A9E2 !important; }
.events-modal-badges .event-badge-status-ongoing { color:#36B449 !important; } .events-modal-badges .event-badge-status-upcoming { color:#b27a00 !important; transform:rotate(2deg); }
.events-modal-title { font-family:var(--font-title) !important; font-size:clamp(1.5rem,4.4vh,1.9rem) !important; color:#222 !important; }
.events-modal-row i { width:34px !important; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; margin-top:0 !important; background:#EC1D23; color:#fff !important; font-size:.9rem !important; }
.events-modal-row:nth-of-type(4) i { background:#28A9E2; } .events-modal-row:nth-of-type(5) i { background:#36B449; } .events-modal-row:nth-of-type(6) i { background:#FDB515; color:#222 !important; }
.events-modal-row-label { color:#5f6368 !important; } .events-modal-row-value { color:#222 !important; font-weight:700 !important; }
.events-modal-desc { color:#4a4a4a !important; background:#fff7dc; border-left:5px solid #FDB515; border-top:0 !important; border-radius:0 12px 12px 0; padding:14px 16px !important; }

/* News menu link + red last word on news pages */
.np h1 .hl { color:#EC1D23; font-family:var(--font-hl); font-weight:800; font-style:normal; }
.nav-links .nl.on { color:#EC1D23; }

/* ═══ MOBILE FIXES ═══ */
/* no sideways panning (clip, unlike hidden, does not create a scroll container) */
@supports (overflow: clip) { html, body { overflow-x: clip; } }

/* header that fits a phone screen */
@media (max-width: 600px) {
    .nav { gap: 8px; padding-left: 4vw; padding-right: 4vw; }
    .nav-brand { min-width: 0; gap: 8px; }
    .nav-brand-logo { height: 64px; max-width: 90px; }
    .nav.scrolled .nav-brand-logo { height: 44px; }
    .brand-text { font-size: .8rem; white-space: nowrap; }
    .nav-right { gap: 6px; flex-shrink: 0; }
}
/* very narrow phones: the logo already says "Wonderful Opol" */
@media (max-width: 340px) { .brand-text { display: none; } }

/* title letters: no finger-triggered hopping or colour flashing on touch screens */
@media (hover: none) {
    .hero h1 .hc { transform: none !important; }
    .hero h1 .hc.hot { color: inherit !important; text-shadow: none !important; }
}

/* Staff Portal link: desktop/laptop only (hidden on phones and small tablets) */
@media (max-width: 1000px) {
    #navDropdown .dropdown-item-muted,
    #navDropdown .dropdown-divider { display: none !important; }
}

/* ═══════════════════════════════════════════════════════════════
   FIX: details window — next photo shows white
   Paste this at the VERY END of landingpage/partials/styles
   (after the "DETAILS WINDOW — POSTCARD" block, so it overrides it).

   Cause: the postcard styles set .om-m-stage { overflow:visible } and
   .om-m-track { overflow:hidden }. The track clipped itself, then slid
   away as a whole, so photo 2 was outside the clip area (white).
   Fix: the STAGE clips, the track just slides.
   ═══════════════════════════════════════════════════════════════ */

.om-m-gal { position:relative; }

/* the stage does the clipping; the white polaroid frame is a border */
.om-m-stage {
    overflow:hidden;
    padding:0;
    border:12px solid #fff;
    border-bottom-width:42px;
    box-sizing:border-box;
}

/* the track only slides — no clipping, every slide is exactly 100% wide */
.om-m-track {
    overflow:visible;
    box-shadow:none;
    border-radius:0;
    width:100%;
    height:100%;
}
.om-m-track > div {
    flex:0 0 100%;
    min-width:100%;
    height:100%;
    background-size:cover;
    background-position:center;
    background-repeat:no-repeat;
}

/* tape moves to the gallery wrapper so it can overhang the clipped stage */
.om-m-stage::before { display:none; }
.om-m-gal::before {
    content:'';
    position:absolute;
    top:16px;
    left:50%;
    width:104px;
    height:28px;
    margin-left:-40px;
    background:var(--kc);
    opacity:.85;
    transform:rotate(3deg);
    clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%);
    box-shadow:0 2px 3px rgba(0,0,0,.2);
    z-index:6;
    pointer-events:none;
}

/* overlays are positioned against the stage's padding box now, so pull them in */
.om-m-arrow.prev { left:10px; }
.om-m-arrow.next { right:10px; }
.om-m-count { left:10px; bottom:10px; }
.om-m-hint  { right:10px; bottom:10px; }

/* mobile */
@media (max-width:820px) {
    .om-m-gal::before { top:10px; }
    .om-m-stage { border-width:8px; border-bottom-width:30px; }
}