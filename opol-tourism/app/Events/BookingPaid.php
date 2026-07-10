<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BookingPaid implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string  $bookingId,
        public string  $guideId,
        public string  $touristName,
        public string  $packageName,
        public string  $bookingDate,
        public float   $totalPrice,
        public int     $groupSize,
        public ?string $meetingPoint,
        public ?string $notes,
        public string  $paidAt,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("guide.{$this->guideId}")];
    }

    public function broadcastAs(): string
    {
        return 'booking.paid';
    }
}