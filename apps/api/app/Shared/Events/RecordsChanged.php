<?php

namespace App\Shared\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class RecordsChanged implements ShouldBroadcastNow
{
    use InteractsWithSockets;

    /**
     * @param  list<string>  $areas
     */
    public function __construct(public readonly int $userId, public readonly array $areas) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("users.{$this->userId}");
    }

    public function broadcastAs(): string
    {
        return 'records.changed';
    }

    /**
     * @return array{areas: list<string>}
     */
    public function broadcastWith(): array
    {
        return ['areas' => $this->areas];
    }
}
