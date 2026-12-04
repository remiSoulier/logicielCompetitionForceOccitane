<?php

namespace App\Events;

use App\Models\Passage;
use App\Models\Platform;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RepetitionUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Passage $passage) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('competition.'.$this->passage->athlete->competition_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'repetition.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'passage_id' => $this->passage->id,
            'athlete_id' => $this->passage->athlete_id,
            'repetitions' => $this->passage->repetitions,
            // Screens of another platform ignore it.
            'plateau_id' => Platform::where('athlete_en_cours_id', $this->passage->athlete_id)->value('id'),
        ];
    }
}
