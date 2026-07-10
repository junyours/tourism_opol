<?php

use Illuminate\Support\Facades\Broadcast;

// ── Tourist check-in channel ──────────────────────
Broadcast::channel('checkins', function ($user) {
    return $user !== null;
});

// ── Guide private channel ─────────────────────────
// Only the guide themselves can subscribe
Broadcast::channel('guide.{guideId}', function ($user, $guideId) {
    return $user->id === $guideId;
});