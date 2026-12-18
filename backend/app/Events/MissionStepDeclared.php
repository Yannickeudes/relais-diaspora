<?php

namespace App\Events;

use App\Models\MissionStep;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MissionStepDeclared implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly MissionStep $step) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('mission.'.$this->step->mission_id)];
    }

    public function broadcastAs(): string
    {
        return 'step.declared';
    }

    public function broadcastWith(): array
    {
        return ['step' => $this->step->toArray()];
    }
}
