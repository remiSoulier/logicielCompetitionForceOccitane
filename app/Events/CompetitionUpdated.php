<?php

namespace App\Events;

use App\Models\Competition;
use App\Services\LiveStateService;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CompetitionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Competition $competition)
    {
    }

    public function broadcastOn(): array
    {
        return [
            new Channel('competition.'.$this->competition->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'competition.updated';
    }

    public function broadcastWith(): array
    {
        return app(LiveStateService::class)->serializeCompetition($this->competition);
    }
}
