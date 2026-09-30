<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RankingUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public int $competitionId)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('competition.'.$this->competitionId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ranking.updated';
    }

    public function broadcastWith(): array
    {
        return ['competition_id' => $this->competitionId];
    }
}
