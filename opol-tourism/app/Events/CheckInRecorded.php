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
        public ?string $sex         = null,
        public ?string $visitType   = null,
        public int     $totalPeople = 1,
        public array   $companions  = [], // [['companion_name'=>..,'sex'=>..,'origin'=>..], ...]
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('checkins')];
    }

    public function broadcastAs(): string
    {
        return 'new-checkin';
    }

    public function broadcastWith(): array
    {
        return [
            'touristName' => $this->touristName,
            'spotName'    => $this->spotName,
            'spotId'      => $this->spotId,
            'barangay'    => $this->barangay,
            'barangayId'  => $this->barangayId,
            'origin'      => $this->origin,
            'visitedAt'   => $this->visitedAt,
            'sex'         => $this->sex,
            'visitType'   => $this->visitType,
            'totalPeople' => $this->totalPeople,
            'companions'  => $this->companions,
        ];
    }
}