<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('checkins', function ($user) {
    return $user !== null;
});