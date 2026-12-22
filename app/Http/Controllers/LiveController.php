<?php

namespace App\Http\Controllers;

use App\Models\Setlist;
use App\Models\Song;
use App\Services\Live;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Live mode's doors. /live sends each person to the right one: the operator to the operator screen,
 * everyone else to the follower screen, and nobody anywhere if no one is live.
 */
class LiveController extends Controller
{
    public function enter(Live $live)
    {
        $session = $live->active();
        if (! $session) {
            return view('live.idle');
        }

        return redirect()->route($session->operator_user_id === auth()->id() ? 'live.operator' : 'live.follower');
    }

    public function operator(Live $live)
    {
        $session = $live->active();
        if (! $session || $session->operator_user_id !== auth()->id()) {
            return redirect()->route('live');
        }

        return view('live.operator', ['session' => $session]);
    }

    public function follower(Live $live)
    {
        $session = $live->active();
        if (! $session || $session->operator_user_id === auth()->id()) {
            return redirect()->route('live');
        }

        return view('live.follower', ['session' => $session]);
    }

    public function start(Request $request, Live $live)
    {
        Gate::authorize('lead-live');

        $data = $request->validate([
            'song' => ['required', 'string', 'exists:songs,slug'],
            'setlist' => ['nullable', 'integer', 'exists:setlists,id'],
        ]);

        $setlist = isset($data['setlist']) ? Setlist::find($data['setlist']) : null;
        $song = Song::listed()->where('slug', $data['song'])->firstOrFail();
        // only a song that is in that setlist can be played "from" it
        if ($setlist && ! $setlist->items()->where('song_id', $song->id)->exists()) {
            $setlist = null;
        }

        [$session, $started] = $live->start($request->user(), $song, $setlist);

        if ($session->operator_user_id !== $request->user()->id) {
            return redirect()->route('live')->with('toast', $session->operator->name.' is already live. Joining.');
        }

        return redirect()->route('live.operator');
    }

    public function state(Live $live)
    {
        return response()->json($live->state($live->active()))->header('Cache-Control', 'no-store');
    }
}
