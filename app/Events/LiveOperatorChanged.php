<?php

namespace App\Events;

use App\Models\LiveSession;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent only by App\Services\Live, after it has checked who is asking. Phones cannot send these:
 * the channel has no client events, so the server is the only voice on it. Broadcast at once, not queued,
 * so a tap reaches the team without a queue worker running.
 */
class LiveOperatorChanged implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public LiveSession $session) {}

    public function broadcastOn(): array
    {
        return [new PresenceChannel('live')];
    }

    public function broadcastAs(): string
    {
        return 'operator';
    }

    public function broadcastWith(): array
    {
        return [
            'session' => $this->session->id,
            'index' => $this->session->current_section,
            'song' => $this->session->song_id,
            'operator' => $this->session->operator_user_id,
            'live' => $this->session->isLive(),
        ];
    }
}
