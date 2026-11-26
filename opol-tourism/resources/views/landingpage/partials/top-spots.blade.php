{{--
    Most Visited + Top Rated  (landing page)
    Save as: resources/views/landingpage/partials/top-spots.blade.php
    Data: LandingController@index  ($mostVisited, $topRated)
--}}
@php
    // Only the top 3 of each list, so the section always fits one screen
    $top = [
        'visited' => array_slice(collect($mostVisited ?? [])->values()->all(), 0, 3),
        'rated'   => array_slice(collect($topRated ?? [])->values()->all(), 0, 3),
    ];
    $topGroups = [
        ['key' => 'visited', 'title' => 'Most Visited', 'icon' => 'bi-fire'],
        ['key' => 'rated',   'title' => 'Top Rated',    'icon' => 'bi-star-fill'],
    ];
@endphp

@if(!empty($top['visited']) || !empty($top['rated']))
<style>
.sep-band.tops-band { position:relative; z-index:6; height:auto; min-height:0; padding:clamp(18px,3.2vh,34px) clamp(14px,4vw,20px) clamp(16px,3vh,30px); }
.tops-band .sep-in { width:100%; max-width:1100px; margin:0 auto; }
.tops-band .sep-eyebrow { font-size:.85rem; margin-bottom:0; }
.tops-band h3 { font-size:clamp(1.2rem,2.6vw,1.9rem); margin:0 0 4px; }
.tops-band .sep-in > p { font-size:.88rem; margin:0 0 4px; }

.tops-group { margin-top:clamp(10px,2vh,18px); text-align:left; }
.tops-title { display:flex; align-items:center; gap:8px; margin:0 0 8px; font-size:clamp(.92rem,1.6vw,1rem); font-weight:800; }
.tops-title i { color:#FDB515; }

.tops-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:clamp(8px,1.4vw,14px); }
.tops-grid .spot-card {
    position:relative; width:auto; min-height:0; margin:0; overflow:hidden; aspect-ratio:auto;
    /* two rows of cards must fit under the heading in one screen */
    height:clamp(120px, calc((100svh - 330px) / 2), 210px);
    border-radius:14px;
}
.tops-grid .spot-card:not([data-id]) { cursor:default; }
.tops-grid .spot-card img, .tops-grid .spot-ph { width:100%; height:100%; object-fit:cover; }
.tops-grid .spot-ph { display:flex; align-items:center; justify-content:center; font-size:2rem; }
.tops-grid .spot-overlay { padding:10px 12px; min-width:0; }
.tops-grid .spot-name {
    font-size:clamp(.78rem,1.1vw,.88rem); margin-bottom:2px; line-height:1.2;
    display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;
}
.tops-grid .spot-rate { margin-top:1px; font-size:.72rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.tops-grid .spot-meta { font-size:.66rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; display:block; }
.tops-rank { position:absolute; top:8px; left:8px; z-index:3; min-width:30px; padding:3px 9px; border-radius:99px; background:#FDB515; color:#2a2118; font-size:.7rem; font-weight:800; text-align:center; }

/* small laptops / large tablets: tighter overlay text */
@media(max-width:1000px){
    .tops-grid .spot-overlay { padding:8px 10px; }
    .tops-grid .spot-rate span { display:none; }          /* hide "(12 reviews)", keep the stars + average */
}

/* tablets / phones: each group is a swipeable row, so both still fit one screen */
@media(max-width:800px){
    .tops-grid {
        display:flex; gap:10px; overflow-x:auto; padding-bottom:6px;
        scroll-snap-type:x mandatory; scroll-padding-left:2px; overscroll-behavior-x:contain;
        -webkit-overflow-scrolling:touch; scrollbar-width:none;
    }
    .tops-grid::-webkit-scrollbar { display:none; }
    .tops-grid .spot-card {
        flex:0 0 62%; scroll-snap-align:start;
        height:clamp(110px, calc((100svh - 300px) / 2), 170px);
    }
    .tops-grid .spot-rate span { display:inline; }
}
@media(max-width:480px){
    .tops-grid .spot-card { flex-basis:78%; }
    .tops-band .sep-in > p { display:none; }
    .tops-rank { top:6px; left:6px; min-width:26px; padding:2px 8px; font-size:.64rem; }
}
/* very narrow phones */
@media(max-width:340px){
    .tops-grid .spot-card { flex-basis:88%; }
    .tops-grid .spot-meta { font-size:.6rem; }
}
/* very short screens (landscape phones, small laptop windows) */
@media(max-height:520px){
    .tops-band .sep-in > p { display:none; }
    .tops-grid .spot-card { height:110px; }
    .tops-group { margin-top:8px; }
}
/* tall screens: don't let the cards stretch absurdly */
@media(min-height:1000px) and (min-width:801px){
    .tops-grid .spot-card { height:220px; }
}
</style>

<section class="sep-band tops-band" id="top-spots" aria-label="Most visited and top rated spots">
    <div class="sep-in">
        <div class="sep-eyebrow">Wonderful Opol</div>
        <h3>Visitor favorites</h3>
        <p>The places visitors check in at most and rate highest.</p>

        @foreach($topGroups as $group)
            @if(!empty($top[$group['key']]))
            <div class="tops-group">
                <h4 class="tops-title"><i class="bi {{ $group['icon'] }}"></i> {{ $group['title'] }}</h4>
                <div class="tops-grid">
                    @foreach($top[$group['key']] as $i => $spot)
                        {{-- data-id makes the card open the same popup as the Spots section --}}
                        <div class="spot-card" @if(isset(($spotModal ?? [])[$spot['id']])) data-id="{{ $spot['id'] }}" @endif>
                            <span class="tops-rank">#{{ $i + 1 }}</span>
                            @if($spot['img'])
                                <img src="{{ $spot['img'] }}" alt="{{ $spot['name'] }}" loading="lazy" decoding="async">
                            @else
                                <div class="spot-ph">🏝️</div>
                            @endif
                            <div class="spot-overlay">
                                <div class="spot-name">{{ $spot['name'] }}</div>
                                @if($spot['rating_count'] > 0)
                                    <div class="spot-rate"><i class="bi bi-star-fill"></i> {{ number_format($spot['avg_rating'], 1) }} <span>({{ $spot['rating_count'] }} review{{ $spot['rating_count'] == 1 ? '' : 's' }})</span></div>
                                @endif
                                <div class="spot-meta">
                                    <i class="bi bi-broadcast"></i> {{ number_format($spot['visit_count']) }} visits logged
                                    @if($spot['barangay']) · {{ $spot['barangay'] }} @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        @endforeach
    </div>
</section>
@endif