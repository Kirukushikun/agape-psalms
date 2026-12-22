<?php

namespace App\Events;

use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * "A setlist or a song's chart was changed", sent by App\Support\Revisions after the change is saved.
 * Phones that are showing that page offer a Refresh; nothing is pushed into the page itself.
 * Same channel and same rule as live mode: only the server speaks, and it is broadcast at once.
 */
class ContentChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<string>  $keys  every key this change touches, e.g. ["setlist:3", "setlist:*"]
     * @param  array{v:int, by:?int, name:?string, title:?string, gone:bool}  $revision
     */
    public function __construct(public array $keys, public array $revision) {}

    public function broadcastOn(): array
    {
        return [new PresenceChannel('live')];
    }

    public function broadcastAs(): string
    {
        return 'changed';
    }

    public function broadcastWith(): array
    {
        return ['keys' => $this->keys] + $this->revision;
    }
}
