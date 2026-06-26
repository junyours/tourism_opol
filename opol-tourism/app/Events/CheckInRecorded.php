<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CheckInRecorded implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string  $touristName,
        public string  $spotName,
        public string  $spotId,
        public ?string $barangay,
        public ?string $barangayId,
        public ?string $origin,
        public string  $visitedAt,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('checkins')];
    }

    public function broadcastAs(): string
    {
        return 'new-checkin';
    }
}