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

/* 4. Barangay map: bigger on phones, swipe sideways */
@media (max-width:900px) {
    .bm-mapcard {
        overflow-x:auto !important;
        overflow-y:hidden !important;
        -webkit-overflow-scrolling:touch;
        overscroll-behavior-x:contain;
        scrollbar-width:none;
        border-radius:22px;
    }
    .bm-mapcard::-webkit-scrollbar { display:none; }
    .bm-mapcard svg {
        width:100% !important;
        min-width:880px !important;   /* raise for a taller map (1000px ≈ 330px tall) */
        max-width:none !important;
        height:auto !important;
    }
    .bm-tag { display:none !important; }   /* no hover on touch */
    .bm-text .section-lede::after {
        content:"👆 Swipe the map sideways, then tap a barangay";
        display:block; margin-top:8px;
        font-size:.82rem; font-weight:700; color:#EC1D23;
    }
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

    // 4. barangay map: start scrolled to the middle on phones
    var bm = document.getElementById('bmMapCard');
    if (bm) {
        function centerMap() {
            if (window.innerWidth > 900) return;
            bm.scrollLeft = (bm.scrollWidth - bm.clientWidth) / 2;
        }
        centerMap();
        window.addEventListener('load', centerMap);
    }
})();
</script>