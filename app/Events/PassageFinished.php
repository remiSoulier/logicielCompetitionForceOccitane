<?php

namespace App\Events;

use App\Models\Passage;
use App\Services\LiveStateService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PassageFinished implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Passage $passage)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('competition.'.$this->passage->athlete->competition_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'passage.finished';
    }

    public function broadcastWith(): array
    {
        $state = app(LiveStateService::class);

        return [
            'athlete' => $state->serializeAthlete($this->passage->athlete),
            'passage' => $state->serializePassage($this->passage),
        ];
    }
}
