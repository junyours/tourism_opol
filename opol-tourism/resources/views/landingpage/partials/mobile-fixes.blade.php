<style>
/* ═══ MOBILE FIXES (appended last so it wins the cascade) ═══ */

/* 1. Barangay popup: lock the page behind it, keep scrolling inside the card */
html.bm-lock, html.bm-lock body { overflow:hidden; }
.bm-pop { overscroll-behavior:contain; }
.bm-pop-card { overscroll-behavior:contain; -webkit-overflow-scrolling:touch; }

/* 2. Spots compass: fit the screen, centered, smaller cards so nothing is cut */
@media (max-width:700px) {
    #spots.section { padding-left:3vw; padding-right:3vw; }
    .cp-layout { grid-template-columns:minmax(0,1fr); padding:0; }
    .cp-wrap { width:100%; align-items:center; }
    .cp-stage { --st:min(94vw,520px); --cw:calc(var(--st)*.17); --rad:39%; margin-left:auto; margin-right:auto; }
    .cp-card { border-radius:10px; }
    .cp-card .cp-name { font-size:.56rem; }
    .cp-card:hover, .cp-card:focus-visible, .cp-card.open { width:calc(var(--cw)*1.7); height:calc(var(--cw)*2.1); }
}

/* 3. Details popup: the photo slider was sliding the clip box itself (white slide).
      The white frame is now a border, and the stage clips the sliding track. */
.om-modal { overscroll-behavior:contain; }
.om-m-info { overscroll-behavior:contain; }
.om-m-stage { padding:0; border:12px solid #fff; border-bottom-width:42px; overflow:hidden; }
.om-m-stage::before { display:none; }
/* the track itself must not clip: it is the element that slides, so its own
   clip box slid away with it and left only the white frame showing */
.om-m-stage .om-m-track { overflow:visible; box-shadow:none; }
.om-m-gal { position:relative; }
.om-m-gal::before { content:''; position:absolute; top:18px; left:50%; width:104px; height:28px; margin-left:-52px; background:var(--kc,#EC1D23); opacity:.85; transform:rotate(3deg); clip-path:polygon(4% 0,100% 6%,96% 100%,0 92%); z-index:8; pointer-events:none; }
.om-m-arrow.prev { left:10px; } .om-m-arrow.next { right:10px; }
.om-m-count { left:10px; bottom:10px; } .om-m-hint { right:10px; bottom:10px; }

@media (max-width:820px) {
    .om-modal { padding:3svh 4vw; }
    .om-modal-card { height:min(90svh,720px); max-height:none; border-radius:18px; grid-template-rows:minmax(0,40%) minmax(0,1fr); }
    .om-modal-card::before { border-radius:18px; padding:6px; }
    .om-m-gal { padding:20px 14px 6px; gap:8px; }
    .om-m-stage { border-width:8px; border-bottom-width:8px; }
    .om-m-thumbs button { flex:0 0 40px; height:40px; }
    .om-m-info { padding:18px 16px 20px; }
}

/* 4. Barangay map on phones: red section, FAT steep "\" map, margin on both sides */
@media (max-width:900px) {
    .bm-section {
        background:#8f2a24;
        padding:60px 0 36px;
        overflow:hidden;
    }
    .bm-wrap { display:flex; flex-direction:column; }
    .bm-mapcard {
        --bm-w:92%;                     /* map LENGTH before tilting. Lower = more side margin, higher = less */
        --bm-ratio:2.42;                /* length ÷ thickness. LOWER = FATTER map (try 2.0 very fat, 2.8 slimmer) */
        order:-1;
        height:104vw;                   /* card height. Lower to remove empty red above/below */
        display:flex; align-items:center; justify-content:center;
        background:transparent;
        border:0; border-radius:0; box-shadow:none;
        overflow:visible !important;
        position:relative; z-index:2;
    }
    .bm-mapcard svg {
        flex:none;
        width:var(--bm-w) !important;
        max-width:none !important;
        height:auto !important;
        max-height:none !important;
        aspect-ratio:var(--bm-ratio);
        overflow:visible;
        transform-origin:50% 50%;
    }

    /* "Macajalar Bay" label: the one inside the map would be tilted/stretched,
       so it is replaced by an upright label in the empty bottom-left corner */
    .bm-sea { display:none; }
    .bm-mapcard::after {
        content:"Macajalar Bay";
        position:absolute;
        left:6vw;                       /* move: left / right */
        bottom:8vw;                     /* move: bottom / top */
        z-index:3;
        font-family:var(--font-title);
        font-style:italic;
        font-size:1.15rem;
        letter-spacing:.06em;
        text-transform:uppercase;
        color:rgba(255,235,225,.6);
        pointer-events:none;
    }

    .bm-tag { display:none !important; }   /* no hover on touch */

    /* text sits on the red */
    .bm-text { padding:0 6vw 0; position:relative; z-index:3; margin-top:-4vw; }
    .bm-text h2 { color:#fff; max-width:none; text-shadow:0 2px 12px rgba(40,8,6,.4); }
    .bm-text h2 .hl { color:#ffc9a8; }
    .bm-text .section-lede { color:rgba(255,255,255,.9); max-width:none; margin-bottom:0; }
}
</style>

<script>
(function () {
    // 1. barangay popup: lock page scroll while it is open
    var pop = document.getElementById('bmPop');
    if (pop) {
        var root = document.documentElement;
        function sync() { root.classList.toggle('bm-lock', !pop.hidden); }
        new MutationObserver(sync).observe(pop, { attributes: true, attributeFilter: ['hidden'] });
        sync();
        // touches on the dark backdrop must not scroll the page (iOS)
        pop.addEventListener('touchmove', function (e) { if (!e.target.closest('.bm-pop-card')) e.preventDefault(); }, { passive: false });
    }

    // 2. compass: pull the ring in a bit on phones, keep opened cards on screen
    function compass() {
        var cards = Array.prototype.slice.call(document.querySelectorAll('.cp-card'));
        if (!cards.length) return;
        var n = cards.length;
        cards.forEach(function (c, i) {
            var a = i * (360 / n) * Math.PI / 180;
            c.style.left = 'calc(50% + var(--rad,43%) * ' + Math.sin(a).toFixed(4) + ')';
            c.style.top  = 'calc(50% - var(--rad,43%) * ' + Math.cos(a).toFixed(4) + ')';
            new MutationObserver(function () {
                c.style.translate = '';
                if (!c.classList.contains('open')) return;
                setTimeout(function () {
                    var r = c.getBoundingClientRect(), m = 8, dx = 0;
                    if (r.left < m) dx = m - r.left;
                    else if (r.right > window.innerWidth - m) dx = window.innerWidth - m - r.right;
                    if (dx) c.style.translate = dx + 'px 0';
                }, 460);
            }).observe(c, { attributes: true, attributeFilter: ['class'] });
        });
    }
    compass();

    // 4. barangay map on phones: fat steep "\" tilt, flag stays upright and undistorted
    var bmSvg = document.getElementById('bmSvg');
    if (bmSvg) {
        var BM_ROT = 50;     // degrees. POSITIVE = left side lifted "\". Steeper: 55. Flatter: 45
        var BM_RATIO = 2.42; // keep the same as --bm-ratio in the CSS above
        var NS = 'http://www.w3.org/2000/svg';
        var BM_K = (1016 / 316) / BM_RATIO;   // how much thicker the map is stretched (used to un-stretch the flag)

        function fitMap() {
            var phone = window.innerWidth <= 900;
            bmSvg.setAttribute('viewBox', phone ? '-8 -8 1016 316' : '-40 -40 1080 360');
            bmSvg.setAttribute('preserveAspectRatio', phone ? 'none' : 'xMidYMid meet');
            bmSvg.style.transform = phone ? 'rotate(' + BM_ROT + 'deg)' : '';
        }
        fitMap();
        window.addEventListener('resize', fitMap);

        // the flag lives inside the tilted + thickened map, so undo both around its base
        new MutationObserver(function (muts) {
            if (window.innerWidth > 900) return;
            muts.forEach(function (m) {
                Array.prototype.forEach.call(m.addedNodes, function (n) {
                    if (n.nodeType !== 1 || !n.classList || !n.classList.contains('bm-flag')) return;
                    var mm = (n.getAttribute('transform') || '').match(/translate\(\s*([-\d.]+)[ ,]+([-\d.]+)\s*\)/);
                    if (!mm) return;
                    Array.prototype.forEach.call(bmSvg.querySelectorAll('.bm-flag-up'), function (w) { if (!w.firstChild) w.remove(); });
                    var wrap = document.createElementNS(NS, 'g');
                    wrap.setAttribute('class', 'bm-flag-up');
                    wrap.setAttribute('transform',
                        'translate(' + mm[1] + ' ' + mm[2] + ') ' +
                        'scale(1 ' + (1 / BM_K).toFixed(4) + ') ' +
                        'rotate(' + (-BM_ROT) + ') ' +
                        'translate(' + (-mm[1]) + ' ' + (-mm[2]) + ')');
                    bmSvg.insertBefore(wrap, n);
                    wrap.appendChild(n);
                });
            });
        }).observe(bmSvg, { childList: true });
    }
})();
</script>