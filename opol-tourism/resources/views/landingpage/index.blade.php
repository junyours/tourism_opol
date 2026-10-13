<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Wonderful Opol — Coast, Highland, and Everything Between</title>
<meta name="description" content="Opol Tourism — coastal barangays, hinterland trails, and living culture in Misamis Oriental.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<style>
:root {
    --void:       #050e14;
    --void-rgb:   5,14,20;
    --depth:      #0a1a24;
    --depth-2:    #0f2530;
    --glow-teal:  #e85d4f;
    --glow-teal-rgb: 232,93,79;
    --glow-teal-dim: #c73e2f;
    --glow-coral: #c73e2f;
    --glow-coral-rgb: 199,62,47;
    --foam:       #e8f4f2;
    --mist:       #9fb3b0;
    --line:       rgba(255,255,255,0.10);
    --shadow-strong: rgba(0,0,0,.5);
    --shadow-soft:   rgba(0,0,0,.7);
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
    font-family:'Inter', sans-serif;
    -webkit-font-smoothing:antialiased;
    overflow-x:hidden;
}
h1,h2,h3,h4 { font-family:'Space Grotesk', sans-serif; letter-spacing:-0.01em; }
.mono { font-family:'JetBrains Mono', monospace; }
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
.nav-brand { display:flex; align-items:center; gap:10px; font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:1.05rem; color:var(--foam); }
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
    font-family:'JetBrains Mono',monospace; font-size:.72rem; letter-spacing:.12em; text-transform:uppercase;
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
    font-family:'Space Grotesk',sans-serif; font-weight:600; font-size:.92rem; color:var(--void);
    background:var(--glow-teal); padding:16px 34px; border-radius:999px; display:inline-flex; align-items:center; gap:10px;
    transition:box-shadow var(--dur-base) var(--ease), transform var(--dur-fast) var(--ease);
}
.btn-primary:hover { box-shadow:0 0 34px 6px rgba(var(--glow-teal-rgb),.5); transform:translateY(-2px); color:var(--void); }
.btn-primary:active { transform:translateY(0) scale(.97); transition-duration:var(--dur-fast); }
.btn-ghost {
    font-family:'Space Grotesk',sans-serif; font-weight:600; font-size:.92rem; color:var(--foam);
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
.stat-val { font-family:'JetBrains Mono',monospace; font-size:clamp(1.5rem,2.8vw,2.1rem); font-weight:700; color:var(--glow-teal); line-height:1; }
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
.section-eyebrow { font-family:'JetBrains Mono',monospace; font-size:.7rem; letter-spacing:.14em; text-transform:uppercase; color:var(--glow-coral); margin-bottom:10px; display:flex; align-items:center; gap:10px; }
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
.carousel-caption-title { font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:.85rem; color:var(--foam); }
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
.event-badge { font-family:'JetBrains Mono',monospace; font-size:.62rem; font-weight:600; letter-spacing:.03em; padding:4px 9px; border-radius:999px; text-transform:uppercase; backdrop-filter:blur(6px); }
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
.events-modal-title { font-family:'Space Grotesk',sans-serif; font-weight:700; font-size:1.5rem; color:var(--foam); margin-bottom:16px; line-height:1.25; }
.events-modal-row { display:flex; align-items:flex-start; gap:12px; margin-bottom:14px; }
.events-modal-row i { color:var(--glow-teal); font-size:1rem; margin-top:2px; flex-shrink:0; width:18px; text-align:center; }
.events-modal-row-label { font-size:.68rem; color:var(--mist); text-transform:uppercase; letter-spacing:.04em; font-family:'JetBrains Mono',monospace; margin-bottom:2px; }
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
.spot-name { font-family:'Space Grotesk',sans-serif; font-weight:600; font-size:1.02rem; color:var(--foam); margin-bottom:4px; }
.spot-meta { font-size:.74rem; color:var(--glow-teal); font-family:'JetBrains Mono',monospace; display:flex; align-items:center; gap:5px; }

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
.app-qr-label { font-family:'JetBrains Mono',monospace; font-size:.7rem; color:var(--mist); text-align:center; letter-spacing:.04em; }
.app-qr-label strong { color:var(--glow-teal); display:block; font-size:.78rem; margin-bottom:4px; }

.footer { position:relative; z-index:20; border-top:1px solid var(--line); padding:26px 6vw 20px; background:var(--void); }
.footer-row { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px; margin-bottom:30px; }
.footer-brand { display:flex; align-items:center; gap:10px; font-family:'Space Grotesk',sans-serif; font-weight:700; }
.footer-links { display:flex; gap:26px; flex-wrap:wrap; }
.footer-links a { font-size:.8rem; color:var(--mist); transition:color var(--dur-base) var(--ease); }
.footer-links a:hover { color:var(--glow-teal); }
.footer-support a { display:inline-flex; align-items:center; gap:6px; }
.footer-fine { font-size:.72rem; color:var(--mist); opacity:.6; font-family:'JetBrains Mono',monospace; }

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

a:focus-visible, button:focus-visible { outline:2px solid var(--glow-teal); outline-offset:3px; border-radius:4px; }
</style>
</head>
<body>

<canvas id="particleField"></canvas>

@if(!empty($music['url']))
    {{-- Hidden audio element for the site's background music — the ONE
         track an admin has marked active via Content Manager. No native
         controls (the speaker button below is the only control surface);
         preload="auto" so it's ready to play the moment autoplay is
         attempted, without waiting on a user interaction to even start
         fetching it. --}}
    <audio id="bgMusicPlayer" src="{{ $music['url'] }}" loop preload="none" style="display:none;"></audio>
@endif

<nav class="nav" id="mainNav">
    <div class="nav-brand">
        <img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-block';">
        <span class="nav-brand-dot" style="display:none;"></span>
        Wonderful Opol
    </div>
    <div class="nav-right">
        @if(!empty($music['url']))
            {{-- Speaker button — 3-state cycle: Playing (unmuted) → Muted
                 (still playing, silent) → Stopped (paused, resumes from
                 where it left off) → Playing... See the script block near
                 the end of this file for the actual state machine. --}}
            <button class="nav-music-btn" id="musicToggleBtn" aria-label="Toggle background music" title="Background music">
                <i class="bi bi-volume-up-fill" id="musicToggleIcon"></i>
            </button>
        @endif
        <button class="nav-settings-btn" id="navSettingsBtn" aria-label="Menu" aria-expanded="false">
            <i class="bi bi-list"></i>
        </button>
        <div class="nav-dropdown" id="navDropdown">
            <a href="#about" class="dropdown-item"><i class="bi bi-info-circle"></i> About Opol</a>
            <a href="#highlights" class="dropdown-item"><i class="bi bi-images"></i> Highlights</a>
            <a href="#get-app" class="dropdown-item"><i class="bi bi-qr-code"></i> Get the App</a>
            <div class="dropdown-divider"></div>
            <a href="{{ route('login') }}" class="dropdown-item dropdown-item-muted"><i class="bi bi-gear"></i> Staff Portal</a>
        </div>
    </div>
</nav>

<div class="stack-wrap" style="height:130vh;">

@php
    // Uploaded video files are routed through /media/... (a Laravel route
    // that supports HTTP Range requests) instead of the raw /storage/...
    // URL. `php artisan serve` serves static files WITHOUT Range support,
    // which is exactly what breaks seeking (rewinding / skipping ahead)
    // in a <video>. The result is also host-relative, so it loads the same
    // whether the page was opened on 127.0.0.1 or the ngrok URL.
    // Non-video URLs (images, YouTube/Vimeo links) pass through untouched.
    $videoUrl = function ($url) {
        if (!$url || !preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $url)) return $url;
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        return str_starts_with($path, '/storage/')
            ? '/media/' . substr($path, strlen('/storage/'))
            : $url;
    };

    $heroMediaType = $hero['media_type'] ?? 'none';
    $heroHasMedia  = !empty($hero['media_url']);
    $heroVideoIsBackground = $heroMediaType === 'video' && $heroHasMedia
        && preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $hero['media_url']);
    $heroHasMediaBg = $heroHasMedia && ($heroMediaType === 'image' || $heroVideoIsBackground);
@endphp

@if($heroMediaType === 'image' && $heroHasMedia)
    <div class="hero-sticky-media">
        <div class="hero-panel-photo-bg" style="background-image:linear-gradient(180deg, rgba(var(--void-rgb),.5) 0%, rgba(var(--void-rgb),.58) 25%, rgba(var(--void-rgb),.68) 50%, rgba(var(--void-rgb),.8) 75%, rgba(var(--void-rgb),.92) 100%),url('{{ $hero['media_url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($heroVideoIsBackground)
    <div class="hero-sticky-media">
        <video class="hero-bg-video" src="{{ $videoUrl($hero['media_url']) }}" autoplay muted loop playsinline preload="auto" data-hero-video></video>
        <div class="hero-bg-video-overlay"></div>
    </div>
@endif

<div class="stack-panel" id="panel1" style="z-index:1;@if($heroHasMediaBg) background:transparent; @endif">

@php
    // Same text-only / photo / video pattern as Hero, generalized so it
    // can be reused for About, Highlights, Spots, and Get the App too.
    // $sectionMedia is expected from the controller as e.g.
    // ['about' => ['media_type' => 'image', 'media_url' => '...'], ...].
    // Falls back to 'none' for any section the backend hasn't wired up
    // yet, so this template doesn't break before that migration lands.
    $sectionMediaData = $sectionMedia ?? [];

    $resolveSectionMedia = function ($key) use ($sectionMediaData, $videoUrl) {
        $entry = $sectionMediaData[$key] ?? [];
        $type  = $entry['media_type'] ?? 'none';
        $url   = $entry['media_url'] ?? null;
        $hasMedia  = !empty($url);
        $isVideoBg = $type === 'video' && $hasMedia
            && preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $url);
        return [
            'type'        => $type,
            'url'         => $videoUrl($url),
            'hasMedia'    => $hasMedia,
            'isVideoBg'   => $isVideoBg,
            // Text fields weren't originally part of this closure's
            // output at all (it only ever handled media) — passed
            // through now so section headings can be admin-edited too.
            'eyebrow'     => $entry['eyebrow'] ?? '',
            'title'       => $entry['title'] ?? '',
            'description' => $entry['description'] ?? '',
        ];
    };
@endphp

<section class="hero">
    <div class="hero-eyebrow"><i class="bi bi-compass"></i> {{ $hero['eyebrow'] ?? 'Misamis Oriental, Philippines' }}</div>
    <h1>{{ $hero['title'] ?? 'Coast, plains, and hinterland — all one municipality.' }}</h1>
    @if(!empty($hero['subtitle']))
        <p class="hero-sub">{{ $hero['subtitle'] }}</p>
    @endif
    <div class="hero-actions">
        <a href="#get-app" class="btn-primary"><i class="bi bi-qr-code"></i> Get the Tourist App</a>
        @if($heroMediaType === 'video' && $heroHasMedia && !$heroVideoIsBackground)
            <a href="javascript:void(0)" class="btn-ghost" onclick="openVideoLightbox('{{ $videoUrl($hero['media_url']) }}', 'Opol')"><i class="bi bi-play-circle"></i> Watch Video</a>
        @else
            <a href="#highlights" class="btn-ghost"><i class="bi bi-images"></i> See the Highlights</a>
        @endif
    </div>
</section>

<div class="stats">
    <div class="stat-item reveal">
        <div class="stat-val mono" data-count="{{ $stats['total_spots'] }}">0</div>
        <div class="stat-lbl">Tourist Spots</div>
    </div>
    <div class="stat-item reveal reveal-delay-1">
        <div class="stat-val mono" data-count="{{ $stats['total_visits'] }}">0</div>
        <div class="stat-lbl">Recorded Visits</div>
    </div>
    <div class="stat-item reveal reveal-delay-2">
        <div class="stat-val mono" data-count="{{ $stats['total_guides'] }}">0</div>
        <div class="stat-lbl">Local Guides</div>
    </div>
    <div class="stat-item reveal reveal-delay-3">
        <div class="stat-val mono" data-decimal="{{ $stats['avg_rating'] }}">0.0</div>
        <div class="stat-lbl">Avg. Guide Rating</div>
    </div>
</div>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $eventsMedia = $resolveSectionMedia('events'); @endphp

@if($eventsMedia['type']==='image' && $eventsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:2;">
        <div class="section-panel-photo-bg" style="background-image:linear-gradient(rgba(var(--void-rgb),.58), rgba(var(--void-rgb),.7)),url('{{ $eventsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($eventsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:2;">
        <video class="section-bg-video" src="{{ $eventsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel2" style="z-index:2;@if(($eventsMedia['type']==='image' || $eventsMedia['isVideoBg']) && $eventsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="events">
    <div class="section-eyebrow">{{ $eventsMedia['eyebrow'] }}</div>
    <h2>{{ $eventsMedia['title'] }}</h2>
    <p class="section-lede">
        @if($events->count() > 0)
            {{ $events->count() }} ongoing or upcoming {{ Str::plural('event', $events->count()) }} — tap a card for details.
        @else
            Nothing on the calendar right now — check back soon.
        @endif
    </p>

    @if($events->isEmpty())
        <p style="color:var(--mist);">No events or activities right now — check back soon.</p>
    @else
        <div class="carousel-wrap reveal" id="eventsCarouselWrap">
            <button class="carousel-arrow carousel-arrow-left" onclick="eventsCarouselMove(-1)" aria-label="Previous"><i class="bi bi-chevron-left"></i></button>
            <div class="carousel-track" id="eventsCarouselTrack">
                @foreach($events as $i => $ev)
                <div class="carousel-card" data-index="{{ $i }}" onclick="eventsCardClick({{ $i }})">
                    @if($ev['poster_url'])
                        <img src="{{ $ev['poster_url'] }}" alt="{{ $ev['name'] }}" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                        <div class="carousel-fallback" style="display:none;"><i class="bi bi-calendar-event"></i></div>
                    @else
                        <div class="carousel-fallback"><i class="bi bi-calendar-event"></i></div>
                    @endif
                    <div class="event-card-badges">
                        <span class="event-badge event-badge-type event-badge-{{ $ev['type'] }}">{{ $ev['type_label'] }}</span>
                        <span class="event-badge event-badge-status event-badge-status-{{ strtolower($ev['status']) }}">{{ $ev['status'] }}</span>
                    </div>
                    <div class="carousel-caption">
                        <div class="carousel-caption-title">{{ $ev['name'] }}</div>
                        <div class="carousel-caption-desc"><i class="bi bi-calendar3"></i> {{ \Carbon\Carbon::parse($ev['start_date'])->format('M j') }}@if($ev['location']) · {{ $ev['location'] }}@endif</div>
                    </div>
                </div>
                @endforeach
            </div>
            <button class="carousel-arrow carousel-arrow-right" onclick="eventsCarouselMove(1)" aria-label="Next"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="carousel-dots" id="eventsCarouselDots">
            @foreach($events as $i => $ev)
                <button class="carousel-dot {{ $i === 0 ? 'active' : '' }}" onclick="eventsCarouselGoTo({{ $i }})" aria-label="Go to slide {{ $i + 1 }}"></button>
            @endforeach
        </div>
    @endif
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $aboutMedia = $resolveSectionMedia('about'); @endphp

@if($aboutMedia['type']==='image' && $aboutMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:3;">
        <div class="section-panel-photo-bg" style="background-image:linear-gradient(rgba(var(--void-rgb),.58), rgba(var(--void-rgb),.7)),url('{{ $aboutMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($aboutMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:3;">
        <video class="section-bg-video" src="{{ $aboutMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel3" style="z-index:3;@if(($aboutMedia['type']==='image' || $aboutMedia['isVideoBg']) && $aboutMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="about">
    <div class="section-eyebrow">{{ $aboutMedia['eyebrow'] }}</div>
    <h2>{{ $aboutMedia['title'] }}</h2>
    <div class="about-copy reveal">
        @if($aboutMedia['description'])
            {!! nl2br(e($aboutMedia['description'])) !!}
        @else
        <p>Opol sits along <strong>Macajalar Bay</strong> in Misamis Oriental, but the bay is only one edge of it. Moving inland, the terrain flattens into <strong>farmland and residential plains</strong>, then rises again through <strong>hinterland barangays</strong> in the highlands — three genuinely different landscapes inside one municipality.</p>
        <p>This app is how it's actually tracked: <strong>real check-ins</strong> at real attractions across all three terrains, <strong>rated tour guides</strong> you can book directly, and packages built around what's genuinely here.</p>
        @endif
    </div>
    <div class="terrain-grid">
        @foreach($terrainCards as $i => $card)
        <div class="terrain-card reveal reveal-delay-{{ $i }}">
            <div class="terrain-icon"><i class="bi {{ $card['icon'] }}"></i></div>
            <h4>{{ $card['title'] }}</h4>
            <p>{{ $card['description'] }}</p>
        </div>
        @endforeach
    </div>
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $highlightsMedia = $resolveSectionMedia('highlights'); @endphp

@if($highlightsMedia['type']==='image' && $highlightsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:4;">
        <div class="section-panel-photo-bg" style="background-image:linear-gradient(rgba(var(--void-rgb),.58), rgba(var(--void-rgb),.7)),url('{{ $highlightsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($highlightsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:4;">
        <video class="section-bg-video" src="{{ $highlightsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel4" style="z-index:4;@if(($highlightsMedia['type']==='image' || $highlightsMedia['isVideoBg']) && $highlightsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="highlights">
    <div class="section-eyebrow">{{ $highlightsMedia['eyebrow'] }}</div>
    <h2>{{ $highlightsMedia['title'] }}</h2>
    <p class="section-lede">{{ $highlightsMedia['description'] }}</p>

    @php
        $carouselItems = $highlights->take(12)->map(function ($item) use ($videoUrl) {
            // Uploaded videos go through the Range-capable /media route so
            // the lightbox player's seek bar (rewind / skip ahead) works.
            $item['url'] = $videoUrl($item['url']);

            $thumb = ['type' => 'generic', 'src' => null];
            if ($item['media_type'] === 'image') {
                $thumb = ['type' => 'image', 'src' => $item['url']];
            } elseif (preg_match('/\.(mp4|webm|mov|m4v)(\?.*)?$/i', $item['url'])) {
                $thumb = ['type' => 'video-frame', 'src' => $item['url']];
            } elseif (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $item['url'], $m)) {
                $thumb = ['type' => 'image', 'src' => "https://img.youtube.com/vi/{$m[1]}/hqdefault.jpg"];
            }
            $item['thumb'] = $thumb;
            return $item;
        });
    @endphp

    @if($carouselItems->isEmpty())
        <p style="color:var(--mist);">Highlights are being curated — check back soon.</p>
    @else
        <div class="carousel-wrap reveal">
            <button class="carousel-arrow carousel-arrow-left" onclick="carouselMove(-1)" aria-label="Previous"><i class="bi bi-chevron-left"></i></button>
            <div class="carousel-track" id="carouselTrack">
                @foreach($carouselItems as $i => $item)
                <div class="carousel-card" data-index="{{ $i }}"
                     onclick="carouselCardClick({{ $i }}, {{ $item['media_type'] === 'video' ? 'true' : 'false' }}, '{{ $item['url'] }}', '{{ addslashes($item['title']) }}')">
                    @if($item['thumb']['type'] === 'image')
                        <img src="{{ $item['thumb']['src'] }}" alt="{{ $item['title'] }}" loading="lazy" decoding="async" onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                        <div class="carousel-fallback" style="display:none;"><i class="bi bi-image"></i></div>
                    @elseif($item['thumb']['type'] === 'video-frame')
                        <video src="{{ $item['thumb']['src'] }}" preload="metadata" muted playsinline></video>
                        <div class="carousel-play-badge"><i class="bi bi-play-fill"></i></div>
                    @else
                        <div class="carousel-fallback"><i class="bi bi-play-circle-fill"></i></div>
                    @endif
                    <div class="carousel-caption">
                        <div class="carousel-caption-title">{{ $item['title'] }}</div>
                        @if(!empty($item['description']))
                            <div class="carousel-caption-desc">{{ $item['description'] }}</div>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            <button class="carousel-arrow carousel-arrow-right" onclick="carouselMove(1)" aria-label="Next"><i class="bi bi-chevron-right"></i></button>
        </div>
        <div class="carousel-dots" id="carouselDots">
            @foreach($carouselItems as $i => $item)
                <button class="carousel-dot {{ $i === 0 ? 'active' : '' }}" onclick="carouselGoTo({{ $i }})" aria-label="Go to slide {{ $i + 1 }}"></button>
            @endforeach
        </div>
    @endif
</section>

</div>
</div>

<div class="stack-wrap" style="height:130vh;">
@php $spotsMedia = $resolveSectionMedia('spots'); @endphp

@if($spotsMedia['type']==='image' && $spotsMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:5;">
        <div class="section-panel-photo-bg" style="background-image:linear-gradient(rgba(var(--void-rgb),.58), rgba(var(--void-rgb),.7)),url('{{ $spotsMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($spotsMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:5;">
        <video class="section-bg-video" src="{{ $spotsMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay-flat"></div>
    </div>
@endif

<div class="stack-panel" id="panel5" style="z-index:5;@if(($spotsMedia['type']==='image' || $spotsMedia['isVideoBg']) && $spotsMedia['hasMedia']) background:transparent; @endif">

<section class="section" id="spots">
    <div class="section-eyebrow">{{ $spotsMedia['eyebrow'] }}</div>
    <h2>{{ $spotsMedia['title'] }}</h2>
    <p class="section-lede">{{ $spotsMedia['description'] }}</p>
    <div class="spots-grid">
        @forelse($featuredSpots as $i => $spot)
        <div class="spot-card reveal reveal-delay-{{ min($i, 3) }}">
            @if(!empty($spot->img))
                <img src="{{ $spot->img }}" alt="{{ $spot->name }}" loading="lazy" decoding="async" onerror="this.closest('.spot-card').style.display='none'">
            @else
                <div class="spot-ph">🏝️</div>
            @endif
            <div class="spot-overlay">
                <div class="spot-name">{{ $spot->name }}</div>
                @if($spot->visit_count > 0)
                    <div class="spot-meta"><i class="bi bi-broadcast"></i> {{ number_format($spot->visit_count) }} visits logged</div>
                @else
                    <div class="spot-meta"><i class="bi bi-sparkle"></i> Newly listed</div>
                @endif
            </div>
        </div>
        @empty
        <p style="color:var(--mist);">Spots are being added — check back soon.</p>
        @endforelse
    </div>
</section>

</div>
</div>

<div class="stack-wrap" style="height:100vh;">

@php $appBandMedia = $resolveSectionMedia('get-app'); @endphp
@php $appCardMedia = $resolveSectionMedia('get-app-card'); @endphp

@if($appBandMedia['type']==='image' && $appBandMedia['hasMedia'])
    <div class="hero-sticky-media" style="z-index:6;">
        <div class="section-panel-photo-bg" style="background-image:linear-gradient(180deg, rgba(var(--void-rgb),.5) 0%, rgba(var(--void-rgb),.75) 100%),url('{{ $appBandMedia['url'] }}');background-size:cover;background-position:center;"></div>
    </div>
@endif
@if($appBandMedia['isVideoBg'])
    <div class="hero-sticky-media" style="z-index:6;">
        <video class="section-bg-video" src="{{ $appBandMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="section-bg-video-overlay"></div>
    </div>
@endif

<div class="stack-panel" id="panel6" style="z-index:6;@if(($appBandMedia['type']==='image' || $appBandMedia['isVideoBg']) && $appBandMedia['hasMedia']) background:transparent; @endif">

<div class="app-band reveal" id="get-app">
    @if($appCardMedia['type']==='image' && $appCardMedia['hasMedia'])
        <div class="app-band-card-bg" style="background-image:linear-gradient(155deg, rgba(var(--void-rgb),.35), rgba(var(--void-rgb),.55)),url('{{ $appCardMedia['url'] }}');background-size:cover;background-position:center;"></div>
    @endif
    @if($appCardMedia['isVideoBg'])
        <video class="app-band-card-bg-video" src="{{ $appCardMedia['url'] }}" muted loop playsinline preload="none" data-lazy-video></video>
        <div class="app-band-card-bg-overlay"></div>
    @endif
    <div class="app-band-inner">
        <div class="app-copy">
            <div class="section-eyebrow" style="margin-bottom:12px;">{{ $appBandMedia['eyebrow'] }}</div>
            <h2>{{ $appBandMedia['title'] }}</h2>
            <p>{{ $appBandMedia['description'] }}</p>
            <div class="app-features">
                <div class="app-feature"><i class="bi bi-check-circle"></i> Book guides &amp; packages directly</div>
                <div class="app-feature"><i class="bi bi-check-circle"></i> QR check-in at every listed spot</div>
                <div class="app-feature"><i class="bi bi-check-circle"></i> Rate guides after your tour</div>
            </div>
        </div>
        <div class="app-qr-side">
            <a href="{{ $appDownloadUrl ?? url('/download') }}" class="app-qr-box" style="display:block;text-decoration:none;" title="Click to open the download link, or scan with your phone">
                @if($appQrSvg)
                    <img src="{{ $appQrSvg }}" alt="Scan or click to download the Wonderful Opol app" width="150" height="150">
                @else
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($appDownloadUrl ?? url('/download')) }}" alt="Scan or click to download the Wonderful Opol app" width="150" height="150">
                @endif
            </a>
            <div class="app-qr-label"><strong>SCAN TO DOWNLOAD</strong>Wonderful Opol — Tourist App</div>
        </div>
    </div>
</div>

</div>
</div>

<div class="video-lightbox" id="videoLightbox" onclick="closeVideoLightbox(event)">
    <div class="video-lightbox-inner">
        <button class="video-lightbox-close" onclick="closeVideoLightbox(event)"><i class="bi bi-x-lg"></i></button>
        <div id="videoLightboxFrame"></div>
    </div>
</div>

<div class="events-modal" id="eventsModal" onclick="closeEventsModal(event)">
    <div class="events-modal-inner">
        <button class="events-modal-close" onclick="closeEventsModal(event)"><i class="bi bi-x-lg"></i></button>
        <div id="eventsModalBody"></div>
    </div>
</div>

<script>
window.EVENTS_DATA = @json($events);
</script>

<footer class="footer">
    <div class="footer-row">
        <div class="footer-brand"><img src="{{ asset('storage/images/logo_opol.png') }}" alt="Opol Tourism" class="nav-brand-logo" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-block';"><span class="nav-brand-dot" style="display:none;"></span> Wonderful Opol</div>
        <div class="footer-links">
            <a href="#about">About</a>
            <a href="#highlights">Highlights</a>
            <a href="#get-app">Get the App</a>
        </div>
        @if(!empty($supportEmail) || !empty($supportPhone))
        <div class="footer-links footer-support">
            @if(!empty($supportEmail))
                <a href="mailto:{{ $supportEmail }}"><i class="bi bi-envelope"></i> {{ $supportEmail }}</a>
            @endif
            @if(!empty($supportPhone))
                <a href="tel:{{ $supportPhone }}"><i class="bi bi-telephone"></i> {{ $supportPhone }}</a>
            @endif
        </div>
        @endif
    </div>
    <div class="footer-fine">© {{ date('Y') }} Opol Tourism Office · Misamis Oriental, Philippines</div>
</footer>

<script>
(function () {
    const track = document.getElementById('carouselTrack');
    if (!track) return;

    const cards = Array.from(track.querySelectorAll('.carousel-card'));
    const dots  = Array.from(document.querySelectorAll('.carousel-dot'));
    let activeIndex = 0;

    const wrap = document.querySelector('.carousel-wrap');

    function updateCarousel() {
        const n = cards.length;
        // Computed directly from the section's own CSS rules (max-width:
        // 1280px, padding: 6vw) rather than measuring wrap.offsetWidth —
        // that measurement was coming back far narrower than the section's
        // actual rendered width, which was the real cause of the cards
        // staying clustered/overlapping in the middle.
        const sidePadding = Math.max(24, window.innerWidth * 0.06);
        const containerWidth = Math.min(window.innerWidth, 1280) - sidePadding * 2;
        const cardHalf = (cards[0]?.offsetWidth || 250) / 2;
        const arrowSpace = 64;
        const spread = Math.max(130, containerWidth / 2 - cardHalf - arrowSpace);
        cards.forEach((card, i) => {
            let offset = i - activeIndex;
            if (offset > n / 2) offset -= n;
            if (offset < -n / 2) offset += n;

            const abs = Math.abs(offset);
            if (abs > 3) {
                card.style.opacity = '0';
                card.style.pointerEvents = 'none';
                card.style.zIndex = 0;
                return;
            }
            const translateX = offset * spread;
            const rotateY    = offset * -32;
            const translateZ = -abs * 90;
            const scale      = 1 - abs * 0.14;
            const opacity    = 1 - abs * 0.3;
            card.style.transform = `translateX(${translateX}px) translateZ(${translateZ}px) rotateY(${rotateY}deg) scale(${scale})`;
            card.style.opacity = String(Math.max(opacity, 0.15));
            card.style.zIndex = String(100 - abs);
            card.style.pointerEvents = 'auto';
        });
        dots.forEach((dot, i) => dot.classList.toggle('active', i === activeIndex));
    }

    window.carouselMove = function (direction) {
        activeIndex = (activeIndex + direction + cards.length) % cards.length;
        updateCarousel();
    };
    window.carouselGoTo = function (index) {
        activeIndex = index;
        updateCarousel();
    };
    window.carouselCardClick = function (index, isVideo, url, title) {
        if (index !== activeIndex) {
            activeIndex = index;
            updateCarousel();
            return;
        }
        if (isVideo) openVideoLightbox(url, title);
    };

    let startX = 0, isDragging = false, dragMoved = false;
    function dragStart(x) { startX = x; isDragging = true; dragMoved = false; }
    function dragEnd(x) {
        if (!isDragging) return;
        const diff = startX - x;
        if (Math.abs(diff) > 40) {
            dragMoved = true;
            carouselMove(diff > 0 ? 1 : -1);
        }
        isDragging = false;
    }

    track.addEventListener('touchstart', e => dragStart(e.touches[0].clientX), { passive: true });
    track.addEventListener('touchend', e => dragEnd(e.changedTouches[0].clientX));

    track.addEventListener('mousedown', e => { dragStart(e.clientX); e.preventDefault(); });
    window.addEventListener('mouseup', e => { if (isDragging) dragEnd(e.clientX); });

    track.addEventListener('click', e => {
        if (dragMoved) { e.stopPropagation(); dragMoved = false; }
    }, true);

    let autoTimer = null;
    let resumeTimer = null;

    function startAuto() {
        clearInterval(autoTimer);
        autoTimer = setInterval(() => { if (!document.hidden) carouselMove(1); }, 4000);
    }
    function pauseAuto() {
        clearInterval(autoTimer);
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(startAuto, 5000);
    }

    wrap.addEventListener('mouseenter', pauseAuto);
    wrap.addEventListener('touchstart', pauseAuto, { passive: true });
    const _move = window.carouselMove, _goTo = window.carouselGoTo;
    window.carouselMove = (d) => { _move(d); pauseAuto(); };
    window.carouselGoTo = (i) => { _goTo(i); pauseAuto(); };

    window.addEventListener('resize', updateCarousel);

    startAuto();
    updateCarousel();
})();

function toEmbedUrl(url) {
    const yt = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/);
    if (yt) return `https://www.youtube.com/embed/${yt[1]}?autoplay=1`;
    const vimeo = url.match(/vimeo\.com\/(\d+)/);
    if (vimeo) return `https://player.vimeo.com/video/${vimeo[1]}?autoplay=1`;
    return url;
}

function isUploadedVideoFile(url) {
    return /\.(mp4|webm|mov|m4v)(\?.*)?$/i.test(url);
}

function openVideoLightbox(url, title) {
    // Pause the site's background music while a video is playing —
    // it's resumed automatically when the lightbox closes (see
    // closeVideoLightboxNow below and window.bgMusic further down).
    if (window.bgMusic) window.bgMusic.pauseForVideo();
    const frame = document.getElementById('videoLightboxFrame');
    if (isUploadedVideoFile(url)) {
        frame.innerHTML = `<video src="${url}" title="${title}" controls autoplay playsinline style="width:100%;height:100%;background:#000;"></video>`;
    } else {
        frame.innerHTML = `<iframe src="${toEmbedUrl(url)}" title="${title}" allow="autoplay; fullscreen" allowfullscreen></iframe>`;
    }
    document.getElementById('videoLightbox').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeVideoLightboxNow() {
    const lb = document.getElementById('videoLightbox');
    const wasOpen = lb.classList.contains('open');
    lb.classList.remove('open');
    document.getElementById('videoLightboxFrame').innerHTML = '';
    document.body.style.overflow = '';
    // Only resume the music if a video was actually open, and only if
    // it was playing before the video started (the resume function
    // checks that itself — a track the visitor stopped stays stopped).
    if (wasOpen && window.bgMusic) window.bgMusic.resumeAfterVideo();
}
function closeVideoLightbox(e) {
    if (e.target.id !== 'videoLightbox' && !e.target.closest('.video-lightbox-close')) return;
    closeVideoLightboxNow();
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeVideoLightboxNow();
});

// ── Events carousel ── same 3D coverflow mechanics as the
// Highlights carousel above, duplicated with its own scoped element IDs
// rather than generalizing the existing IIFE into a shared multi-instance
// component — keeps the already-working Highlights carousel completely
// untouched while this one gets its own independent state.
(function () {
    const track = document.getElementById('eventsCarouselTrack');
    if (!track) return;

    const cards = Array.from(track.querySelectorAll('.carousel-card'));
    const dots  = Array.from(document.querySelectorAll('#eventsCarouselDots .carousel-dot'));
    let activeIndex = 0;

    const wrap = document.getElementById('eventsCarouselWrap');

    function updateCarousel() {
        const n = cards.length;
        const sidePadding = Math.max(24, window.innerWidth * 0.06);
        const containerWidth = Math.min(window.innerWidth, 1280) - sidePadding * 2;
        const cardHalf = (cards[0]?.offsetWidth || 250) / 2;
        const arrowSpace = 64;
        const spread = Math.max(130, containerWidth / 2 - cardHalf - arrowSpace);
        cards.forEach((card, i) => {
            let offset = i - activeIndex;
            if (offset > n / 2) offset -= n;
            if (offset < -n / 2) offset += n;

            const abs = Math.abs(offset);
            if (abs > 3) {
                card.style.opacity = '0';
                card.style.pointerEvents = 'none';
                card.style.zIndex = 0;
                return;
            }
            const translateX = offset * spread;
            const rotateY    = offset * -32;
            const translateZ = -abs * 90;
            const scale      = 1 - abs * 0.14;
            const opacity    = 1 - abs * 0.3;
            card.style.transform = `translateX(${translateX}px) translateZ(${translateZ}px) rotateY(${rotateY}deg) scale(${scale})`;
            card.style.opacity = String(Math.max(opacity, 0.15));
            card.style.zIndex = String(100 - abs);
            card.style.pointerEvents = 'auto';
        });
        dots.forEach((dot, i) => dot.classList.toggle('active', i === activeIndex));
    }

    window.eventsCarouselMove = function (direction) {
        activeIndex = (activeIndex + direction + cards.length) % cards.length;
        updateCarousel();
    };
    window.eventsCarouselGoTo = function (index) {
        activeIndex = index;
        updateCarousel();
    };
    window.eventsCardClick = function (index) {
        if (index !== activeIndex) {
            activeIndex = index;
            updateCarousel();
            return;
        }
        openEventsModal(index);
    };

    let startX = 0, isDragging = false, dragMoved = false;
    function dragStart(x) { startX = x; isDragging = true; dragMoved = false; }
    function dragEnd(x) {
        if (!isDragging) return;
        const diff = startX - x;
        if (Math.abs(diff) > 40) {
            dragMoved = true;
            eventsCarouselMove(diff > 0 ? 1 : -1);
        }
        isDragging = false;
    }

    track.addEventListener('touchstart', e => dragStart(e.touches[0].clientX), { passive: true });
    track.addEventListener('touchend', e => dragEnd(e.changedTouches[0].clientX));

    track.addEventListener('mousedown', e => { dragStart(e.clientX); e.preventDefault(); });
    window.addEventListener('mouseup', e => { if (isDragging) dragEnd(e.clientX); });

    track.addEventListener('click', e => {
        if (dragMoved) { e.stopPropagation(); dragMoved = false; }
    }, true);

    let autoTimer = null;
    let resumeTimer = null;

    function startAuto() {
        clearInterval(autoTimer);
        autoTimer = setInterval(() => { if (!document.hidden) eventsCarouselMove(1); }, 4500);
    }
    function pauseAuto() {
        clearInterval(autoTimer);
        clearTimeout(resumeTimer);
        resumeTimer = setTimeout(startAuto, 5000);
    }

    if (wrap) {
        wrap.addEventListener('mouseenter', pauseAuto);
        wrap.addEventListener('touchstart', pauseAuto, { passive: true });
    }
    const _move = window.eventsCarouselMove, _goTo = window.eventsCarouselGoTo;
    window.eventsCarouselMove = (d) => { _move(d); pauseAuto(); };
    window.eventsCarouselGoTo = (i) => { _goTo(i); pauseAuto(); };

    window.addEventListener('resize', updateCarousel);

    startAuto();
    updateCarousel();
})();

// ── Events details modal ──
function openEventsModal(index) {
    const ev = (window.EVENTS_DATA || [])[index];
    if (!ev) return;

    const start = new Date(ev.start_date);
    const end   = new Date(ev.end_date);
    const sameDay = start.toDateString() === end.toDateString();
    const dateFmt = (d) => d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    const timeFmt = (d) => d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });

    const dateLine = sameDay
        ? `${dateFmt(start)} · ${timeFmt(start)}–${timeFmt(end)}`
        : `${dateFmt(start)} – ${dateFmt(end)}`;

    const typeBadgeClass = ev.type === 'activity' ? 'event-badge-type-activity' : 'event-badge-type-event';
    const statusBadgeClass = ev.status.toLowerCase() === 'ongoing' ? 'event-badge-status-ongoing' : 'event-badge-status-upcoming';

    const images = Array.isArray(ev.images) && ev.images.length > 0 ? ev.images : (ev.poster_url ? [ev.poster_url] : []);

    let photoHtml;
    if (images.length === 0) {
        photoHtml = `<div class="events-modal-photo-fallback"><i class="bi bi-calendar-event"></i></div>`;
    } else if (images.length === 1) {
        photoHtml = `<div class="events-modal-photo-slider"><img src="${images[0]}" alt="${ev.name}" style="height:260px;"></div>`;
    } else {
        const slides = images.map(url => `<img src="${url}" alt="${ev.name}">`).join('');
        const dots = images.map((_, i) => `<button class="events-modal-slider-dot${i === 0 ? ' active' : ''}" onclick="modalSliderGoTo(${i})" aria-label="Photo ${i + 1}"></button>`).join('');
        photoHtml = `
        <div class="events-modal-photo-slider">
            <button class="events-modal-slider-arrow events-modal-slider-arrow-left" onclick="modalSliderMove(-1)" aria-label="Previous photo"><i class="bi bi-chevron-left"></i></button>
            <div class="events-modal-photo-track" id="modalPhotoTrack">${slides}</div>
            <button class="events-modal-slider-arrow events-modal-slider-arrow-right" onclick="modalSliderMove(1)" aria-label="Next photo"><i class="bi bi-chevron-right"></i></button>
            <div class="events-modal-slider-dots" id="modalPhotoDots">${dots}</div>
        </div>`;
    }
    window._modalSlideCount = images.length;
    window._modalSlideIndex = 0;

    const locationRow = ev.location ? `
        <div class="events-modal-row">
            <i class="bi bi-geo-alt"></i>
            <div>
                <div class="events-modal-row-label">Location</div>
                <div class="events-modal-row-value">${ev.location}${ev.venue ? ' — ' + ev.venue : ''}</div>
            </div>
        </div>` : '';

    const contactRow = (ev.contact_person || ev.contact_phone) ? `
        <div class="events-modal-row">
            <i class="bi bi-telephone"></i>
            <div>
                <div class="events-modal-row-label">Contact</div>
                <div class="events-modal-row-value">${ev.contact_person || ''}${ev.contact_person && ev.contact_phone ? ' · ' : ''}${ev.contact_phone || ''}</div>
            </div>
        </div>` : '';

    const descHtml = ev.description ? `<p class="events-modal-desc">${ev.description}</p>` : '';

    document.getElementById('eventsModalBody').innerHTML = `
        ${photoHtml}
        <div class="events-modal-body">
            <div class="events-modal-badges">
                <span class="event-badge ${typeBadgeClass}">${ev.type_label}</span>
                <span class="event-badge ${statusBadgeClass}">${ev.status}</span>
            </div>
            <div class="events-modal-title">${ev.name}</div>
            <div class="events-modal-row">
                <i class="bi bi-calendar3"></i>
                <div>
                    <div class="events-modal-row-label">Date</div>
                    <div class="events-modal-row-value">${dateLine}</div>
                </div>
            </div>
            ${locationRow}
            ${contactRow}
            ${descHtml}
        </div>
    `;

    document.getElementById('eventsModal').classList.add('open');
    document.body.style.overflow = 'hidden';
    startModalAutoSlide();
}
function closeEventsModal(e) {
    if (e.target.id !== 'eventsModal' && !e.target.closest('.events-modal-close')) return;
    document.getElementById('eventsModal').classList.remove('open');
    document.body.style.overflow = '';
    stopModalAutoSlide();
}
// Same 4s auto-advance as the mobile app's event detail slider. Manual
// interaction (arrow/dot click) resets the timer rather than fighting
// it, same as swiping does on mobile — see modalSliderGoTo below.
function startModalAutoSlide() {
    stopModalAutoSlide();
    if ((window._modalSlideCount || 0) <= 1) return;
    window._modalSlideTimer = setInterval(() => modalSliderMove(1), 4000);
}
function stopModalAutoSlide() {
    clearInterval(window._modalSlideTimer);
}
function modalSliderGoTo(index) {
    const track = document.getElementById('modalPhotoTrack');
    if (!track) return;
    const count = window._modalSlideCount || 1;
    window._modalSlideIndex = ((index % count) + count) % count;
    track.style.transform = `translateX(-${window._modalSlideIndex * 100}%)`;
    document.querySelectorAll('#modalPhotoDots .events-modal-slider-dot').forEach((dot, i) => {
        dot.classList.toggle('active', i === window._modalSlideIndex);
    });
    startModalAutoSlide(); // resets the 4s timer on every advance, manual or automatic
}
function modalSliderMove(direction) {
    modalSliderGoTo((window._modalSlideIndex || 0) + direction);
}
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        const modal = document.getElementById('eventsModal');
        if (modal) {
            modal.classList.remove('open');
            document.body.style.overflow = '';
        }
    }
});

const navSettingsBtn = document.getElementById('navSettingsBtn');
const navDropdown = document.getElementById('navDropdown');
navSettingsBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    const isOpen = navDropdown.classList.toggle('open');
    navSettingsBtn.classList.toggle('open', isOpen);
    navSettingsBtn.setAttribute('aria-expanded', isOpen);
});
document.addEventListener('click', (e) => {
    if (!navDropdown.contains(e.target) && e.target !== navSettingsBtn) {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
        navSettingsBtn.setAttribute('aria-expanded', 'false');
    }
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
    }
});
navDropdown.querySelectorAll('a[href^="#"]').forEach(link => {
    link.addEventListener('click', () => {
        navDropdown.classList.remove('open');
        navSettingsBtn.classList.remove('open');
    });
});

// ── Background music: 3-state speaker button ──────────────────────
// Cycle: Playing (unmuted) -> Muted (still playing, silent) -> Stopped
// (paused entirely, resumes from wherever it left off) -> Playing...
// Deliberately three distinct states, not a plain on/off toggle — a
// visitor might want to keep the ambience running quietly in another
// tab (muted) without fully stopping playback, or genuinely stop it
// (freeing the browser from decoding audio at all) rather than just
// silencing it.
(function () {
    const audio = document.getElementById('bgMusicPlayer');
    const btn   = document.getElementById('musicToggleBtn');
    const icon  = document.getElementById('musicToggleIcon');
    if (!audio || !btn || !icon) return; // no active track configured — nothing to wire up

    const ICONS = {
        playing: 'bi-volume-up-fill',
        muted:   'bi-volume-mute-fill',
        stopped: 'bi-volume-off',
    };
    let state = 'stopped'; // set for real once the initial autoplay attempt below resolves

    // ── Video-lightbox hooks ──
    // pauseForVideo() only pauses if the track is actually running
    // right now (playing OR muted-but-running) and remembers that it
    // did. resumeAfterVideo() only resumes in that case — so a track
    // the visitor had already stopped with the speaker button stays
    // stopped after the video closes. The speaker button's own state
    // (playing / muted / stopped) is left untouched throughout, so a
    // track that was muted resumes muted, and one that was playing
    // resumes playing.
    let pausedByVideo = false;
    window.bgMusic = {
        pauseForVideo() {
            if (!audio.paused) {
                audio.pause();
                pausedByVideo = true;
            }
        },
        resumeAfterVideo() {
            if (!pausedByVideo) return;
            pausedByVideo = false;
            audio.play().catch(() => {});
        },
    };

    function applyState(newState) {
        state = newState;
        icon.className = 'bi ' + ICONS[state];
        btn.classList.remove('state-playing', 'state-muted', 'state-stopped');
        btn.classList.add('state-' + state);
        const labels = { playing: 'Mute background music', muted: 'Stop background music', stopped: 'Play background music' };
        btn.setAttribute('aria-label', labels[state]);
        btn.title = labels[state];
    }

    // Attempt genuine autoplay (unmuted) on page load first. Most
    // browsers block this unless the visitor has already interacted
    // with the site before — expected, not an error. Rather than
    // giving up and sitting fully stopped, fall back to MUTED autoplay,
    // which is allowed by virtually every browser's autoplay policy
    // regardless of prior interaction. The track is then genuinely
    // running and looping from the moment the page loads (silently) —
    // the very next click just unmutes it instantly, rather than
    // needing to start playback from scratch.
    let pendingUnmute = false; // true only in the muted-autoplay-fallback case — the first click should simply unmute, not follow the normal muted -> stopped cycle step, since the visitor never chose to mute it themselves
    // The autoplay attempt waits for the page 'load' event so the mp3 never competes
    // with the hero video, fonts and first paint for bandwidth.
    function tryAutoplay() {
        audio.muted = false;
        const playAttempt = audio.play();
        if (playAttempt && typeof playAttempt.then === 'function') {
            playAttempt
                .then(() => applyState('playing'))
                .catch(() => {
                    audio.muted = true;
                    const mutedAttempt = audio.play();
                    if (mutedAttempt && typeof mutedAttempt.then === 'function') {
                        mutedAttempt
                            .then(() => { pendingUnmute = true; applyState('muted'); })
                            .catch(() => applyState('stopped')); // even muted autoplay was blocked (rare) — genuinely nothing playing
                    } else {
                        pendingUnmute = true;
                        applyState('muted');
                    }
                });
        } else {
            // Very old browsers without a Promise-returning play() — assume
            // it worked, since there's no reliable way to check otherwise.
            applyState('playing');
        }
    }
    if (document.readyState === 'complete') tryAutoplay();
    else window.addEventListener('load', tryAutoplay, { once: true });

    btn.addEventListener('click', () => {
        if (pendingUnmute) {
            // First click after a muted-autoplay fallback — just
            // unmute what's already running, rather than the normal
            // muted -> stopped step (which would pause a track the
            // visitor never actually chose to mute).
            pendingUnmute = false;
            audio.muted = false;
            applyState('playing');
            return;
        }
        if (state === 'playing') {
            audio.muted = true;
            applyState('muted');
        } else if (state === 'muted') {
            audio.pause(); // currentTime is left untouched, so resuming continues from here
            applyState('stopped');
        } else {
            // 'stopped' -> resume from audio.currentTime, unmuted. This
            // click is a genuine user gesture, so play() is guaranteed
            // to succeed here regardless of the earlier autoplay outcome.
            audio.muted = false;
            audio.play().catch(() => {
                // Should not realistically happen off a direct click,
                // but fall back to showing Stopped rather than a stuck
                // "Playing" button if it somehow does.
                applyState('stopped');
            });
            applyState('playing');
        }
    });
})();

const stackWraps = Array.from(document.querySelectorAll('.stack-wrap')).slice(0, -1).map(wrap => ({
    wrap, panel: wrap.querySelector('.stack-panel'), scrollable: 0, last: -1
}));

function measureStack() {
    const viewportH = window.innerHeight;
    stackWraps.forEach(w => { w.scrollable = w.wrap.offsetHeight - viewportH; w.last = -1; });
}

function updateStackDepth() {
    stackWraps.forEach(w => {
        if (!w.panel) return;
        if (w.scrollable <= 0) {
            if (w.last !== 0) { w.panel.style.transform = ''; w.panel.style.filter = ''; w.last = 0; }
            return;
        }
        const top = w.wrap.getBoundingClientRect().top;
        const progress = Math.min(Math.max(-top / w.scrollable, 0), 1);
        // Panels that are fully above/below the viewport sit at a constant 0 or 1 -
        // skip them instead of rewriting transform + filter on every scroll frame.
        const rounded = Math.round(progress * 200) / 200;
        if (rounded === w.last) return;
        w.last = rounded;
        w.panel.style.transform = `scale(${1 - rounded * 0.08})`;
        w.panel.style.filter = `brightness(${1 - rounded * 0.35})`;
    });
}

let stackTicking = false;
window.addEventListener('scroll', () => {
    if (stackTicking) return;
    stackTicking = true;
    requestAnimationFrame(() => { updateStackDepth(); stackTicking = false; });
}, { passive: true });
window.addEventListener('resize', () => { measureStack(); updateStackDepth(); });
measureStack();
updateStackDepth();

const nav = document.getElementById('mainNav');
window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 40);
}, { passive: true });

const revealEls = document.querySelectorAll('.reveal');
const revealObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            entry.target.classList.add('visible');
            revealObserver.unobserve(entry.target);
        }
    });
}, { threshold: 0.15, rootMargin: '0px 0px -60px 0px' });
revealEls.forEach(el => revealObserver.observe(el));

function animateCount(el, target, decimal = false) {
    const duration = 1400;
    const start = performance.now();
    function tick(now) {
        const progress = Math.min((now - start) / duration, 1);
        const eased = 1 - Math.pow(1 - progress, 3);
        const value = target * eased;
        el.textContent = decimal ? value.toFixed(1) : Math.floor(value).toLocaleString();
        if (progress < 1) requestAnimationFrame(tick);
        else el.textContent = decimal ? target.toFixed(1) : target.toLocaleString();
    }
    requestAnimationFrame(tick);
}
const counters = document.querySelectorAll('[data-count], [data-decimal]');
const countObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            const el = entry.target;
            if (el.dataset.count) animateCount(el, parseInt(el.dataset.count, 10));
            else animateCount(el, parseFloat(el.dataset.decimal), true);
            countObserver.unobserve(el);
        }
    });
}, { threshold: 0.5 });
counters.forEach(el => countObserver.observe(el));

if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const canvas = document.getElementById('particleField');
    const ctx = canvas.getContext('2d');
    let particles = [];
    let running = true;

    // The canvas is position:fixed, so it only ever needs to cover the VIEWPORT.
    // (It used to be as tall as the whole page - several million pixels cleared
    // and redrawn every frame, almost all of it off screen.)
    function resize() {
        canvas.width = window.innerWidth;
        canvas.height = window.innerHeight;
    }

    function colors() {
        const styles = getComputedStyle(document.documentElement);
        return {
            teal:  styles.getPropertyValue('--glow-teal-rgb').trim()  || '232,93,79',
            coral: styles.getPropertyValue('--glow-coral-rgb').trim() || '199,62,47',
        };
    }

    // One pre-rendered glowing dot per colour, drawn with drawImage() - far cheaper
    // than ctx.shadowBlur on every particle on every frame.
    function makeSprite(rgb) {
        const size = 32, c = document.createElement('canvas');
        c.width = c.height = size;
        const g = c.getContext('2d');
        const grad = g.createRadialGradient(size / 2, size / 2, 0, size / 2, size / 2, size / 2);
        grad.addColorStop(0,   `rgba(${rgb},1)`);
        grad.addColorStop(0.25, `rgba(${rgb},0.55)`);
        grad.addColorStop(1,   `rgba(${rgb},0)`);
        g.fillStyle = grad;
        g.fillRect(0, 0, size, size);
        return c;
    }
    const col = colors();
    const sprites = { teal: makeSprite(col.teal), coral: makeSprite(col.coral) };

    function initParticles() {
        const count = Math.min(26, Math.max(10, Math.floor(window.innerWidth / 55)));
        particles = Array.from({ length: count }, () => ({
            x: Math.random() * canvas.width,
            y: Math.random() * canvas.height,
            r: Math.random() * 1.6 + 0.4,
            speed: Math.random() * 0.25 + 0.05,
            drift: Math.random() * 0.3 - 0.15,
            alpha: Math.random() * 0.5 + 0.15,
            coral: Math.random() > 0.82,
        }));
    }
    resize();
    initParticles();
    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => { resize(); initParticles(); }, 150);
    });

    function draw() {
        if (!running) return;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        particles.forEach(p => {
            p.y -= p.speed;
            p.x += p.drift;
            if (p.y < -10) { p.y = canvas.height + 10; p.x = Math.random() * canvas.width; }
            const size = p.r * 7;
            ctx.globalAlpha = p.alpha;
            ctx.drawImage(p.coral ? sprites.coral : sprites.teal, p.x - size / 2, p.y - size / 2, size, size);
        });
        ctx.globalAlpha = 1;
        requestAnimationFrame(draw);
    }
    draw();

    // No animation frames while the tab is in the background
    document.addEventListener('visibilitychange', () => {
        const visible = !document.hidden;
        if (visible && !running) { running = true; draw(); }
        else if (!visible) running = false;
    });

    window.updateParticleTheme = () => {};
}

// ── Section background videos: load + play only while on screen ─────────
// Only the hero video starts immediately. Every other background video has
// preload="none" and is started when it scrolls near the viewport and paused
// when it leaves - so the page no longer downloads and decodes six videos at
// once. Skipped entirely for visitors who asked for reduced motion or Data Saver.
(function () {
    const lazyVideos = Array.from(document.querySelectorAll('video[data-lazy-video]'));
    const heroVideo  = document.querySelector('video[data-hero-video]');
    // Only Data Saver stops the muted background videos. (Windows "Show
    // animations: off" reports reduced-motion, and that used to silently
    // stop every video, so it is deliberately not checked here.)
    const saver  = navigator.connection && navigator.connection.saveData;

    // Hero: always start it (autoplay can be blocked until the file is ready).
    if (heroVideo && !saver) {
        const startHero = () => { heroVideo.muted = true; heroVideo.play().catch(() => {}); };
        startHero();
        heroVideo.addEventListener('canplay', startHero, { once: true });
        window.addEventListener('load', startHero, { once: true });
    }

    if (saver) {
        lazyVideos.forEach(v => { v.pause(); v.preload = 'none'; });
        return;
    }
    if (!('IntersectionObserver' in window)) { lazyVideos.forEach(v => { v.muted = true; v.play().catch(() => {}); }); return; }

    const io = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            const v = entry.target;
            if (entry.isIntersecting) { v.muted = true; v.play().catch(() => {}); }
            else v.pause();
        });
    }, { rootMargin: '300px 0px', threshold: 0 });
    lazyVideos.forEach(v => io.observe(v));
})();
</script>

</body>
</html>