<?php

namespace App\Livewire\Live;

use App\Models\LiveSession;
use App\Models\User;
use App\Services\Live;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Attributes\Renderless;
use Livewire\Component;

/**
 * 08 Live · operator. The bottom bar is the song's sections in the order they are sung. Every action
 * is checked again against the session's current operator, so a phone that was handed over cannot go on moving the band.
 */
class Operator extends Component
{
    public int $sessionId;

    public function mount(int $session): void
    {
        $this->sessionId = $session;
    }

    private function session(): LiveSession
    {
        return LiveSession::findOrFail($this->sessionId);
    }

    /** @return bool false if I am no longer the operator (the page then goes to the live entrance) */
    #[Renderless]
    public function go(int $index, Live $live): bool
    {
        try {
            $live->section($this->session(), auth()->user(), $index);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    /** Move the whole team to another song of the setlist. */
    public function song(int $position, Live $live)
    {
        try {
            $live->song($this->session(), auth()->user(), $position);
        } catch (AuthorizationException) {
        }

        return $this->redirectRoute('live');
    }

    public function handOver(int $userId, Live $live)
    {
        try {
            $live->handOver($this->session(), auth()->user(), User::findOrFail($userId));
        } catch (AuthorizationException) {
        }

        return $this->redirectRoute('live');
    }

    public function end(Live $live)
    {
        try {
            $live->end($this->session(), auth()->user());
        } catch (AuthorizationException) {
        }

        return $this->redirectRoute('library');
    }

    public function render(Live $live)
    {
        $session = $this->session()->load('song', 'setlist');

        return view('livewire.live.operator', [
            'session' => $session,
            'v' => $live->view($session, auth()->user(), band: false),
            'people' => User::where('active', true)->where('id', '!=', auth()->id())->whereNotNull('pin_hash')->orderBy('name')->get(),
        ]);
    }
}
