{{--
    Insights modal  (opened by openInsights() from the dashboard's Insights button)
    Data: DashboardController@insights  (route: admin.dashboard.insights)
    Needs from the dashboard: $barangays, currentPeriod, CSS tokens and @keyframes mIn.
--}}

@push('styles')
<style>
/* ── Insights modal ───────────────────────────────────────────── */
.in-bd { position:fixed; inset:0; background:rgba(24,24,27,.45); backdrop-filter:blur(4px); z-index:9997; display:none; align-items:center; justify-content:center; padding:20px; }
.in-bd.open { display:flex; }
.in-modal { background:#fff; width:100%; max-width:860px; max-height:90vh; border-radius:18px; display:flex; flex-direction:column; overflow:hidden; box-shadow:0 24px 64px rgba(0,0,0,.28); animation:mIn .22s cubic-bezier(.4,0,.2,1); color:var(--ink); }
.in-head { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; padding:16px 20px 12px; border-bottom:1px solid var(--border); }
.in-title { font-size:1.02rem; font-weight:900; display:flex; align-items:center; gap:8px; }
.in-title i { color:#d97706; }
.in-sub { font-size:.72rem; color:var(--ink-3); margin-top:2px; min-height:1em; }
.in-x { border:0; background:var(--off-white); width:30px; height:30px; border-radius:8px; color:var(--ink-3); cursor:pointer; flex-shrink:0; }
.in-x:hover { color:var(--ink); }
.in-tools { display:flex; flex-wrap:wrap; align-items:center; gap:8px; padding:12px 20px; border-bottom:1px solid var(--border); background:var(--off-white); }
.in-seg { display:inline-flex; background:#fff; border:1px solid var(--border); border-radius:999px; padding:2px; }
.in-seg button { border:0; background:none; font-family:inherit; font-size:.72rem; font-weight:700; color:var(--ink-3); padding:5px 13px; border-radius:999px; cursor:pointer; }
.in-seg button.on { background:var(--red); color:#fff; }
.in-sel, .in-week { border:1px solid var(--border); border-radius:999px; padding:6px 12px; font-size:.74rem; font-weight:600; font-family:inherit; color:var(--ink); background:#fff; outline:none; }
.in-sel:focus, .in-week:focus { border-color:var(--red); }
.in-body { flex:1; overflow:auto; padding:18px 20px 22px; transition:opacity .15s; }
.in-load { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px; min-height:320px; color:var(--ink-2); font-size:.8rem; font-weight:600; }
.in-spinner { width:38px; height:38px; border-radius:50%; border:4px solid var(--border); border-top-color:var(--red); animation:inSpin .8s linear infinite; }
@keyframes inSpin { to { transform:rotate(360deg); } }
/* fixed size: the modal stays the same while loading and between filters */
.in-modal { height:94vh; }
.in-body { scrollbar-gutter:stable; }
.in-tools { min-height:60px; }
.in-load { height:100%; min-height:0; }
/* smooth fade-in once the data has loaded, one section after another */
.in-body.in-show > * { animation:inFadeUp .4s ease both; }
.in-body.in-show > :nth-child(2) { animation-delay:.05s; }
.in-body.in-show > :nth-child(3) { animation-delay:.1s; }
.in-body.in-show > :nth-child(4) { animation-delay:.15s; }
.in-body.in-show > :nth-child(5) { animation-delay:.2s; }
.in-body.in-show > :nth-child(6) { animation-delay:.25s; }
.in-body.in-show > :nth-child(n+7) { animation-delay:.3s; }
@keyframes inFadeUp { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:none; } }
@media (prefers-reduced-motion: reduce) { .in-body.in-show > * { animation:none; } }
.in-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:10px; margin-bottom:16px; }
.in-card { border:1px solid var(--border); border-radius:12px; padding:12px 13px; background:#fff; }
.in-card .k { font-size:.6rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px; color:var(--ink-3); }
.in-card .v { font-size:1.35rem; font-weight:900; line-height:1.15; margin-top:3px; }
.in-card .s { font-size:.66rem; color:var(--ink-3); margin-top:2px; }
.in-up { color:#16a34a; } .in-down { color:#dc2626; } .in-flat { color:var(--ink-3); }
.in-sec { font-size:.76rem; font-weight:800; margin:0 0 8px; display:flex; align-items:center; gap:6px; }
.in-sec i { color:var(--red); }
.in-hl { list-style:none; margin:0 0 18px; padding:0; display:flex; flex-direction:column; gap:7px; }
.in-hl li { display:flex; gap:9px; align-items:flex-start; font-size:.8rem; line-height:1.45; background:#fffbeb; border:1px solid #fde68a; border-radius:10px; padding:9px 12px; }
.in-hl li i { color:#d97706; margin-top:2px; }
.in-two { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.in-days { display:flex; align-items:flex-end; gap:8px; height:120px; padding:6px 4px 0; border:1px solid var(--border); border-radius:12px; }
.in-day { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:flex-end; height:100%; font-size:.6rem; color:var(--ink-3); gap:3px; }
.in-day b { font-size:.62rem; color:var(--ink); }
.in-day span { display:block; width:100%; max-width:34px; background:rgba(185,28,28,.35); border-radius:6px 6px 0 0; min-height:2px; }
.in-day.top span { background:var(--red); }
.in-rank { list-style:none; margin:0; padding:0; border:1px solid var(--border); border-radius:12px; overflow:hidden; }
.in-rank li { display:flex; align-items:center; gap:8px; padding:8px 12px; font-size:.78rem; border-bottom:1px solid var(--border); }
.in-rank li:last-child { border-bottom:0; }
.in-rank .n { width:16px; font-size:.62rem; font-weight:800; color:var(--ink-3); }
.in-rank .t { flex:1; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.in-rank .c { font-weight:800; color:var(--red); }
.in-empty { text-align:center; color:var(--ink-3); padding:50px 10px; font-size:.82rem; }
@media(max-width:760px){ .in-grid{grid-template-columns:repeat(2,1fr)} .in-two{grid-template-columns:1fr} .in-bd{padding:0} .in-modal{max-height:100vh;height:100vh;border-radius:0} }
/* two columns so Key findings fits on the first screen */
.in-body { min-height:0; padding-top:14px; }
.in-modal { max-width:940px; max-height:94vh; }
.in-grid { margin-bottom:12px; }
.in-hl { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:7px; margin-bottom:14px; }
.in-hl li { padding:8px 11px; align-items:center; }
.in-sub, .in-card .k, .in-card .s { color:var(--ink-2); }
@media(max-width:760px){ .in-hl { grid-template-columns:minmax(0,1fr); } .in-modal { max-height:100dvh; height:100dvh; } }
.in-sex { border:1px solid var(--border); border-radius:12px; padding:9px 13px 11px; margin-bottom:12px; }
.in-sex-row { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; margin-bottom:7px; }
.in-sex-row div { display:flex; flex-wrap:wrap; align-items:baseline; gap:5px; font-size:.74rem; }
.in-sex-row i { width:8px; height:8px; border-radius:50%; align-self:center; }
.in-sex-row b { font-size:1.05rem; }
.in-sex-row span { color:var(--ink-2); }
.in-sex-bar { display:flex; height:8px; border-radius:99px; overflow:hidden; background:var(--border); }
/* Overall Insight: one paragraph — headline, reason, next step */
.in-overall { border:1px solid #fde68a; background:linear-gradient(135deg,#fffbeb,#fff); border-radius:12px; padding:12px 15px 11px; margin-bottom:14px; }
.in-overall .t { display:flex; align-items:center; gap:6px; font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.5px; color:#b45309; }
.in-overall p { margin:6px 0 0; font-size:.86rem; line-height:1.65; color:var(--ink); }
.in-overall small { display:block; margin-top:7px; font-size:.64rem; color:var(--ink-3); }
</style>
@endpush

{{-- ── Insights modal ── --}}
<div class="in-bd" id="inBd" onclick="if(event.target===this)closeInsights()">
    <div class="in-modal" role="dialog" aria-modal="true" aria-labelledby="inTitle">
        <div class="in-head">
            <div>
                <div class="in-title" id="inTitle"><i class="bi bi-lightbulb-fill"></i> Insights</div>
                <div class="in-sub" id="inSub">&nbsp;</div>
            </div>
            <button type="button" class="in-x" onclick="closeInsights()" aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="in-tools">
            <div class="in-seg" id="inSeg">
                <button type="button" data-p="overall" class="on">Overall</button>
                <button type="button" data-p="yearly">Yearly</button>
                <button type="button" data-p="monthly">Monthly</button>
                <button type="button" data-p="weekly">Weekly</button>
            </div>
            <select class="in-sel" id="inMonth" data-for="monthly" style="display:none">
                @foreach(range(1,12) as $m)
                    <option value="{{ $m }}" {{ now()->month==$m?'selected':'' }}>{{ \Carbon\Carbon::create(2000, $m, 1)->format('F') }}</option>
                @endforeach
            </select>
            <select class="in-sel" id="inYear" data-for="yearly monthly" style="display:none">
                @foreach(range(now()->year, now()->year-9) as $y)
                    <option value="{{ $y }}" {{ now()->year==$y?'selected':'' }}>{{ $y }}</option>
                @endforeach
            </select>
            <input type="week" class="in-week" id="inWeek" data-for="weekly" style="display:none;color-scheme:light;"
                   value="{{ now()->format('o') }}-W{{ now()->format('W') }}">
            <select class="in-sel" id="inBrgy">
                <option value="">All barangays</option>
                @foreach($barangays as $b)
                    <option value="{{ $b }}">{{ $b }}</option>
                @endforeach
            </select>
        </div>
        <div class="in-body" id="inBody"></div>
    </div>
</div>

<script>
/* Insights modal */
(function () {
    const URL_IN = "{{ route('admin.dashboard.insights') }}";
    const $ = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]));
    const DAYS = ['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
    const SHORT = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    let period = 'overall', ctrl = null;
    const SPINNER = '<div class="in-load" role="status"><div class="in-spinner"></div>Loading insights…</div>';

    const hr = h => { h = ((h % 24) + 24) % 24; return (h % 12 || 12) + (h < 12 ? ' AM' : ' PM'); };
    const num = n => Number(n || 0).toLocaleString();

    function syncControls() {
        document.querySelectorAll('#inSeg button').forEach(b => b.classList.toggle('on', b.dataset.p === period));
        ['inMonth', 'inYear', 'inWeek'].forEach(id => {
            const el = $(id);
            el.style.display = el.dataset.for.split(' ').includes(period) ? '' : 'none';
        });
    }

    function params() {
        const p = { period, barangay: $('inBrgy').value };
        if (period === 'yearly')  p.year = $('inYear').value;
        if (period === 'monthly') { p.month = $('inMonth').value; p.year = $('inYear').value; }
        if (period === 'weekly')  p.week = $('inWeek').value;
        return p;
    }

    async function load() {
        if (period === 'weekly' && !$('inWeek').value) return;
        if (ctrl) ctrl.abort();
        const my = ctrl = new AbortController();
        $('inSub').textContent = '';
        $('inBody').classList.remove('in-show');
        $('inBody').innerHTML = SPINNER;
        try {
            const res = await fetch(`${URL_IN}?${new URLSearchParams(params())}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                cache: 'no-store', signal: my.signal
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            render(await res.json());
            $('inBody').classList.add('in-show');
        } catch (e) {
            if (e.name === 'AbortError') return;
            $('inBody').innerHTML = '<div class="in-empty"><i class="bi bi-exclamation-circle"></i><br>Could not load insights.<br>Please try again.</div>';
        }
    }

    /* Overall Insight — ONE paragraph, free and rule-based but data-driven.
       Every possible finding is scored by how strong it is in the current data; the strongest becomes the
       headline, and the two strongest supply the reason and the next step. So the paragraph changes
       with the data instead of always saying the same thing. Reasons are likely explanations, not proven causes. */
    function buildInsight(d, topDay, dayMax, versus) {
        const b = t => `<b>${t}</b>`;
        const pct = (n, t) => t ? Math.round(n / t * 100) : 0;
        const o = d.origins[0], oTotal = d.originTotal || d.total;
        const oPct = o ? pct(o.count, oTotal) : 0;
        const isLocal = !!o && /opol/i.test(o.name);
        const spot = d.topSpots[0], spotPct = spot ? pct(spot.count, d.total) : 0;
        const brgy = d.topBarangays[0], brgyPct = brgy ? pct(brgy.count, d.total) : 0;
        const country = d.topCountries[0], countryPct = country ? pct(country.count, d.total) : 0;
        const known = d.male + d.female;
        const fPct = known ? Math.round(d.female / known * 100) : 0, mPct = known ? 100 - fPct : 0;
        const sexGap = Math.abs(fPct - mPct), moreSex = d.female > d.male ? 'female' : 'male', lessSex = d.female > d.male ? 'male' : 'female';
        const wkndShare = pct((d.byWeekday[0] || 0) + (d.byWeekday[6] || 0), d.total);   // 2 of 7 days ≈ 29% if evenly spread
        const hasTrend = d.period !== 'overall' && d.prevTotal != null && d.changePct != null;
        const ch = hasTrend ? Math.abs(d.changePct) : 0, up = hasTrend && d.changePct > 0;
        const hour = d.peakHour ? d.peakHour.hour : null;
        const part = hour === null ? null : hour < 11 ? 'morning' : hour < 14 ? 'midday' : hour < 18 ? 'afternoon' : 'evening';

        // each finding: w = strength (higher = more important), head = headline sentence, why = likely reason, act = next step
        const F = [];

        if (hasTrend && ch >= 10) F.push({
            w: 40 + Math.min(ch, 60),
            head: `Visitor check-ins are ${b((up ? 'up ' : 'down ') + ch + '%')} compared with ${versus}, reaching ${b(num(d.total))} in total`,
            why: up ? 'this growth likely comes from stronger awareness of the attractions, events, or seasonal travel'
                    : 'this drop may be due to seasonal slowdown, weather, fewer events, or less promotion in the period',
            act: up ? 'keep the momentum by promoting what is working and preparing guides and services for the higher volume'
                    : 'run a promotion or event to bring visitors back'
        });
        else if (hasTrend && ch <= 3) F.push({
            w: 28,
            head: `Visits are ${b('steady')} at ${b(num(d.total))} check-ins, almost the same as ${versus}`,
            why: 'a stable count usually means a loyal or repeat audience but no new source of visitors',
            act: 'try a new campaign or a new attraction highlight to grow beyond the current level'
        });

        if (o) {
            if (isLocal && oPct >= 50) F.push({
                w: 30 + oPct * 0.7,
                head: `Most visitors are from ${b(esc(o.name))}, making up ${b(oPct + '%')} of recorded origins across ${b(num(d.total))} check-ins`,
                why: 'this is likely because residents can reach the attractions easily and make short, low-cost visits, while awareness outside the municipality is still limited',
                act: 'promote the attractions to nearby cities and other provinces through social media, tour packages, and travel-group partnerships'
            });
            else if (!isLocal && oPct >= 50) F.push({
                w: 30 + oPct * 0.7,
                head: `The largest group of visitors comes from ${b(esc(o.name))}, making up ${b(oPct + '%')} of recorded origins across ${b(num(d.total))} check-ins`,
                why: 'this suggests the destination is already being discovered outside Opol, probably through word of mouth, social media, and good road access, while local residents may be visiting less',
                act: 'make sure guides, transport, and services can handle outside visitors, and encourage Opol residents to visit with local promos'
            });
            else F.push({
                w: 26 + oPct * 0.4,
                head: `Visitors come from a wide mix of places, led by ${b(esc(o.name))} (${b(oPct + '%')}) among ${b(num(d.total))} check-ins`,
                why: 'a spread-out audience shows the attractions are reaching several areas instead of depending on one group',
                act: 'keep promotion across several channels and look at the next-largest origins for places to grow'
            });
        }

        if (country && countryPct >= 5) F.push({
            w: 30 + Math.min(countryPct, 40),
            head: `Foreign visitors are led by ${b(esc(country.name))} (${b(num(country.count))} check-ins, ${countryPct}% of all visits)`,
            why: 'international interest likely comes from travel websites, social media, or relatives living in the area',
            act: 'add English information, signage, and tour options for foreign guests'
        });

        if (spot && spotPct >= 35) F.push({
            w: 35 + spotPct / 2,
            head: `${b(esc(spot.name))} dominates with ${b(spotPct + '%')} of all ${b(num(d.total))} check-ins`,
            why: `one attraction taking this large a share means the others are getting much less attention`,
            act: `feature the less-visited attractions in itineraries and bundles alongside ${esc(spot.name)}`
        });
        else if (spot && d.topSpots.length >= 3 && spotPct <= 20) F.push({
            w: 24,
            head: `Visits are spread evenly across attractions, with ${b(esc(spot.name))} slightly ahead (${spotPct}% of ${b(num(d.total))} check-ins)`,
            why: 'no single attraction carries the tourism, which is a healthy sign',
            act: 'keep all attractions maintained and promoted equally'
        });

        if (brgy && d.topBarangays.length > 1 && brgyPct >= 40) F.push({
            w: 30 + brgyPct / 2,
            head: `Barangay ${b(esc(brgy.name))} receives ${b(brgyPct + '%')} of all visits`,
            why: 'visits likely cluster there because of the main attractions, easier road access, or nearby services',
            act: 'develop and promote attractions in the other barangays to spread the benefit'
        });

        if (known >= 10 && sexGap >= 20) F.push({
            w: 22 + sexGap / 2,
            head: `${b(moreSex.charAt(0).toUpperCase() + moreSex.slice(1))} visitors lead with ${b((d.female > d.male ? fPct : mPct) + '%')} of male and female check-ins`,
            why: `the attractions or activities may appeal more to ${moreSex} visitors, or ${moreSex} groups may travel more often`,
            act: `design activities and promos that also attract ${lessSex} visitors`
        });

        // TIMING — why this day / hour is the busiest, and what to prepare (always explained, not only when it is the top finding)
        let timing = '';
        if (dayMax > 0) {
            const dayShare = pct(dayMax, d.total);
            const dWhy = topDay === 6 ? 'most people are free from work and school, so it is the easiest day for family outings, barkada trips, and group visits'
                : topDay === 0 ? 'it is a day off for most people, often used for family time or the last leisure trip before the work week'
                : topDay === 5 ? 'weekend trips usually start on Friday, with visitors arriving early or after work and school'
                : 'visits on this day likely come from school trips, organized group tours, or work-related visits, since leisure visitors are fewer on weekdays';
            const dAct = (topDay === 6 || topDay === 0 || topDay === 5)
                ? 'add extra staff, guides, parking, and cleanliness before the weekend, and offer weekday promos to spread visitors across the week'
                : 'build group and school packages for this day, and promote weekend activities for families';
            timing += ` ${b(DAYS[topDay])} is the busiest day with ${b(num(dayMax))} check-ins (${dayShare}% of the total) because ${dWhy}.`;
            if (hour !== null) {
                const hWhy = hour >= 17 ? 'visitors likely arrive after work or school, when the heat is lower and the late-afternoon light and evening atmosphere draw people'
                    : hour >= 14 ? 'visitors likely come after lunch and other plans earlier in the day'
                    : hour >= 11 ? 'visits likely follow lunch and travel time around midday'
                    : 'visitors probably prefer cooler hours or start their tours early';
                const hAct = hour >= 17 ? 'make sure lighting, security, and staff are ready until closing, and promote sunset and evening activities'
                    : hour >= 14 ? 'keep staff and services ready in the afternoon, and promote the quieter morning hours with offers'
                    : hour >= 11 ? 'prepare food, rest areas, and shade for the midday crowd'
                    : 'open and staff early, and promote the quieter afternoon hours with offers';
                timing += ` Check-ins peak around ${b(hr(hour))} (${b(num(d.peakHour.count))}) because ${hWhy}. To prepare: ${dAct}; and ${hAct}.`;
            } else {
                timing += ` To prepare: ${dAct}.`;
            }
        }

        if (!F.length) return `${b(num(d.total))} check-ins were recorded in this period, but there is not enough variety in the data yet to point out a clear pattern.${timing}`;
        F.sort((x, y) => y.w - x.w);

        const top = F[0], second = F[1];
        const reasons = [cap(top.why)].concat(second ? ['Also, ' + second.why] : []);
        const acts = [top.act].concat(second ? [second.act] : []);
        const small = d.total < 30
            ? ` Note that this is based on only ${b(num(d.total))} check-ins, so treat it as an early signal.` : '';
        return `${top.head}. ${reasons.join('. ')}. Next step: ${acts.join(', and ')}.${timing}${small}`;
    }
    const cap = t => t.charAt(0).toUpperCase() + t.slice(1);

    function render(d) {
        $('inSub').textContent = d.label || '';
        if (!d.total) {
            $('inBody').innerHTML = '<div class="in-empty"><i class="bi bi-inbox" style="font-size:1.6rem;display:block;margin-bottom:8px"></i>No check-ins in this period.</div>';
            return;
        }

        const dayMax = Math.max(...d.byWeekday), topDay = d.byWeekday.indexOf(dayMax);
        const unit = d.period === 'yearly' ? 'year' : d.period === 'monthly' ? 'month' : 'week';
        const versus = d.isPartial ? `the same point last ${unit}` : `the previous ${unit}`;
        let changeHtml = '<span class="in-flat">—</span>', changeSub = 'No earlier period to compare';
        if (d.prevTotal !== null && d.prevTotal !== undefined) {
            if (d.changePct === null) { changeHtml = '<span class="in-flat">New</span>'; changeSub = `Nothing in ${versus}`; }
            else {
                const up = d.changePct > 0, flat = d.changePct === 0;
                changeHtml = `<span class="${flat ? 'in-flat' : (up ? 'in-up' : 'in-down')}">${up ? '▲ ' : (flat ? '' : '▼ ')}${Math.abs(d.changePct)}%</span>`;
                changeSub = `vs ${num(d.prevTotal)} in ${versus}`;
            }
        }

        const tips = [];
        tips.push(`<i class="bi bi-people-fill"></i><span><b>${num(d.total)}</b> check-ins were recorded across <b>${num(d.activeDays)}</b> active ${d.activeDays === 1 ? 'day' : 'days'} (about <b>${d.avgPerDay}</b> per day).</span>`);
        if (d.changePct !== null && d.prevTotal !== null) {
            tips.push(`<i class="bi bi-graph-${d.changePct >= 0 ? 'up' : 'down'}-arrow"></i><span>${d.changePct === 0 ? 'Visits are <b>level</b> with' : `Visits are <b>${d.changePct > 0 ? 'up' : 'down'} ${Math.abs(d.changePct)}%</b> compared with`} ${versus}.</span>`);
        }
        if (dayMax > 0) tips.push(`<i class="bi bi-calendar-week"></i><span><b>${DAYS[topDay]}</b> is the busiest day of the week (${num(dayMax)} check-ins).</span>`);
        if (d.peakHour) tips.push(`<i class="bi bi-clock"></i><span>The busiest check-in hour is <b>${hr(d.peakHour.hour)}–${hr(d.peakHour.hour + 1)}</b>.</span>`);
        if (d.peakDate && d.period !== 'overall') tips.push(`<i class="bi bi-star-fill"></i><span>Busiest date: <b>${esc(d.peakDate.date)}</b> with ${num(d.peakDate.count)} check-ins.</span>`);
        if (d.topSpots[0]) tips.push(`<i class="bi bi-geo-alt-fill"></i><span><b>${esc(d.topSpots[0].name)}</b> is the most visited attraction (${num(d.topSpots[0].count)}).</span>`);
        if (d.topBarangays[0]) tips.push(`<i class="bi bi-pin-map-fill"></i><span><b>${esc(d.topBarangays[0].name)}</b> receives the most visitors among barangays.</span>`);
        if (d.origins[0]) tips.push(`<i class="bi bi-compass"></i><span>The largest visitor origin is <b>${esc(d.origins[0].name)}</b> (${Math.round(d.origins[0].count / (d.originTotal || d.total) * 100)}% of recorded origins).</span>`);
        if (d.topCountries[0]) tips.push(`<i class="bi bi-globe-americas"></i><span>Top foreign country: <b>${esc(d.topCountries[0].name)}</b> (${num(d.topCountries[0].count)}).</span>`);
        // Male and female only: percentages are shares of these two.
        const known = d.male + d.female;
        const femalePct = known ? Math.round(d.female / known * 100) : 0;
        const malePct = known ? 100 - femalePct : 0;
        const sexRows = [['Female', d.female, '#b91c1c', femalePct], ['Male', d.male, '#2563eb', malePct]];
        tips.push(`<i class="bi bi-gender-ambiguous"></i><span>${!known ? 'No male or female records for this selection.'
            : d.female === d.male ? `Female and male check-ins are <b>equal</b> (${num(d.female)} each).`
            : `<b>${d.female > d.male ? 'Female' : 'Male'}</b> check-ins are higher: <b>${num(d.female)} female</b> (${femalePct}%) and <b>${num(d.male)} male</b> (${malePct}%).`}</span>`);
        const sexPanel = `
            <div class="in-sec"><i class="bi bi-gender-ambiguous"></i>Visitors by sex: female and male</div>
            <div class="in-sex">
                <div class="in-sex-row">${sexRows.map(([n, c, col, p]) => `<div><i style="background:${col}"></i>${n}<b>${num(c)}</b><span>${p}%</span></div>`).join('')}</div>
                <div class="in-sex-bar">${sexRows.map(([, , col, p]) => `<i style="width:${p}%;background:${col}"></i>`).join('')}</div>
            </div>`;

        const rank = (title, icon, items) => `<div><div class="in-sec"><i class="bi ${icon}"></i>${title}</div>` +
            (items.length ? `<ul class="in-rank">${items.map((x, i) => `<li><span class="n">${i + 1}</span><span class="t" title="${esc(x.name)}">${esc(x.name)}</span><span class="c">${num(x.count)}</span></li>`).join('')}</ul>`
                          : '<div class="in-empty" style="padding:18px">No data</div>') + '</div>';

        $('inBody').innerHTML = `
            <div class="in-overall">
                <div class="t"><i class="bi bi-stars"></i>Overall Insight</div>
                <p>${buildInsight(d, topDay, dayMax, versus)}</p>
            </div>
            <div class="in-grid">
                <div class="in-card"><div class="k">Total visits</div><div class="v">${num(d.total)}</div><div class="s">${esc(d.label)}</div></div>
                ${d.period === 'overall'
                    ? `<div class="in-card"><div class="k">Busiest day</div><div class="v">${DAYS[topDay]}</div><div class="s">${num(dayMax)} check-ins</div></div>`
                    : `<div class="in-card"><div class="k">Change</div><div class="v">${changeHtml}</div><div class="s">${changeSub}</div></div>`}
                <div class="in-card"><div class="k">Daily average</div><div class="v">${d.avgPerDay}</div><div class="s">over ${num(d.activeDays)} active ${d.activeDays === 1 ? 'day' : 'days'}</div></div>
                <div class="in-card"><div class="k">Peak hour</div><div class="v">${d.peakHour ? hr(d.peakHour.hour) : '—'}</div><div class="s">${d.peakHour ? num(d.peakHour.count) + ' check-ins' : ''}</div></div>
            </div>
            ${sexPanel}
            <div class="in-sec"><i class="bi bi-lightbulb-fill" style="color:#d97706"></i>Key findings</div>
            <ul class="in-hl">${tips.map(t => `<li>${t}</li>`).join('')}</ul>
            <div class="in-sec"><i class="bi bi-calendar-week"></i>Visits by day of week</div>
            <div class="in-days" style="margin-bottom:16px">${d.byWeekday.map((c, i) => `<div class="in-day ${i === topDay && dayMax > 0 ? 'top' : ''}"><b>${num(c)}</b><span style="height:${dayMax ? Math.max(2, Math.round(c / dayMax * 78)) : 2}px"></span>${SHORT[i]}</div>`).join('')}</div>
            <div class="in-two">
                ${rank('Top attractions', 'bi-geo-alt-fill', d.topSpots)}
                ${d.topBarangays.length ? rank('Top barangays', 'bi-pin-map-fill', d.topBarangays) : rank('Top origins', 'bi-compass', d.origins)}
            </div>`;
    }

    window.openInsights = function () {
        // start from whatever the dashboard is currently showing
        period = (typeof currentPeriod !== 'undefined') ? currentPeriod : 'overall';
        const val = id => document.getElementById(id)?.value;
        if (period === 'yearly')  { $('inYear').value = val('yearlyYear') || $('inYear').value; }
        if (period === 'monthly') { $('inMonth').value = val('monthlyMonth') || $('inMonth').value; $('inYear').value = val('monthlyYear') || $('inYear').value; }
        if (period === 'weekly')  { $('inWeek').value = val('weeklyWeek') || $('inWeek').value; }
        $('inBrgy').value = val(period + 'Brgy') || '';
        $('inSub').textContent = '';
        $('inBody').classList.remove('in-show');
        $('inBody').innerHTML = SPINNER;
        syncControls();
        $('inBd').classList.add('open');
        document.body.style.overflow = 'hidden';
        load();
    };
    window.closeInsights = function () {
        $('inBd').classList.remove('open');
        document.body.style.overflow = '';
        if (ctrl) ctrl.abort();
    };

    document.addEventListener('DOMContentLoaded', () => {
        $('inSeg').addEventListener('click', e => {
            const b = e.target.closest('button'); if (!b) return;
            period = b.dataset.p; syncControls(); load();
        });
        ['inMonth', 'inYear', 'inWeek', 'inBrgy'].forEach(id => $(id).addEventListener('change', load));
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('inBd').classList.contains('open')) closeInsights(); });
    });
})();
</script>