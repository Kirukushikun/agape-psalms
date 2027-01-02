<?php

namespace App\Livewire\Live;

use App\Models\LiveSession;
use App\Models\UserSongSetting;
use App\Services\Chords;
use App\Services\Live;
use Livewire\Component;

/**
 * 09 Live · band member. While following, the screen shows the band's key with no capo and jumps when
 * the operator taps. After leaving, it stops jumping and the person's own key and capo come back;
 * rejoining returns to wherever the band is now.
 */
class Follower extends Component
{
    public int $sessionId;

    public bool $following = true;

    public function mount(int $session): void
    {
        $this->sessionId = $session;
    }

    private function session(): LiveSession
    {
        return LiveSession::findOrFail($this->sessionId)->load('song', 'setlist');
    }

    /** An Admin ends live mode for everyone, for when whoever started it has gone (Live::end checks the role). */
    public function endForEveryone(Live $live)
    {
        $live->end($this->session(), auth()->user());
        session()->flash('toast', 'Live mode ended for everyone.');

        return $this->redirectRoute('library');
    }

    public function leave(): void
    {
        $this->following = false;
    }

    public function rejoin(): void
    {
        $this->following = true;
    }

    public function keyUp(): void
    {
        $this->shift(1);
    }

    public function keyDown(): void
    {
        $this->shift(-1);
    }

    public function capoUp(): void
    {
        $this->capo(1);
    }

    public function capoDown(): void
    {
        $this->capo(-1);
    }

    /** Own key and capo only exist after leaving; while following the band's are shown. */
    private function shift(int $by): void
    {
        if ($this->following) {
            return;
        }
        $session = $this->session();
        $current = app(Live::class)->view($session, auth()->user(), band: false)['key'];
        $next = Chords::shiftKey($current, $by);
        $this->remember($session, ['key' => $next === $session->song->key ? null : $next]);
    }

    private function capo(int $by): void
    {
        if ($this->following) {
            return;
        }
        $session = $this->session();
        $mine = UserSongSetting::where('user_id', auth()->id())->where('song_id', $session->song_id)->first();
        $this->remember($session, ['capo' => UserSongSetting::storeCapo(auth()->user(), UserSongSetting::capoFor(auth()->user(), $mine) + $by)]);
    }

    private function remember(LiveSession $session, array $values): void
    {
        UserSongSetting::updateOrCreate(['user_id' => auth()->id(), 'song_id' => $session->song_id], $values);
    }

    public function render(Live $live)
    {
        $session = $this->session();

        return view('livewire.live.follower', [
            'session' => $session,
            'v' => $live->view($session, auth()->user(), band: $this->following),
            'operator' => $session->operator,
        ]);
    }
}
