<?php

namespace App\Livewire\Settings;

use App\Exceptions\InvalidBackup;
use App\Models\Activity;
use App\Models\Setlist;
use App\Models\Song;
use App\Services\Backup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Settings: who you are, your own defaults, sign out. Scaffold: nothing is saved. */
#[Layout('components.layouts.app', ['title' => 'Settings', 'tabs' => false])]
class Index extends Component
{
    use WithFileUploads;

    public string $textSize = 'M';

    /** The backup file the admin chose, and what restoring it would do (never the data itself: it stays in the upload). */
    public $file = null;

    public ?array $preview = null;

    /** 'add' keeps what is here; 'replace' lets the backup's version win. */
    public string $mode = 'add';

    public int $capo = 0;

    public function setTextSize(string $size): void
    {
        if (in_array($size, ['S', 'M', 'L'], true)) {
            $this->textSize = $size;
        }
    }

    public function capoUp(): void
    {
        $this->capo = min(7, $this->capo + 1);
    }

    public function capoDown(): void
    {
        $this->capo = max(0, $this->capo - 1);
    }

    /** A backup file was chosen: read it, say what is in it, ask before touching anything. */
    public function updatedFile(Backup $backup): void
    {
        Gate::authorize('manage-people');

        $this->preview = null;
        $this->mode = 'add';
        try {
            $this->validateOnly('file', ['file' => ['required', 'file', 'max:25600']], ['file.max' => 'That file is too big to be a backup.']);
            $this->preview = $backup->preview($backup->parse($this->file->get()));
            $this->dispatch('open-sheet', name: 'restore');
        } catch (InvalidBackup $e) {
            $this->discard();
            $this->dispatch('toast', message: $e->getMessage());
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->discard();
            $this->dispatch('toast', message: $e->validator->errors()->first());
        }
    }

    public function restore(Backup $backup): void
    {
        Gate::authorize('manage-people');

        if (! $this->file) {
            return;
        }
        try {
            $done = $backup->restore($backup->parse($this->file->get()), $this->mode === 'replace');
        } catch (InvalidBackup $e) {
            $this->discard();
            $this->dispatch('close-sheet');
            $this->dispatch('toast', message: $e->getMessage());

            return;
        }

        $this->discard();
        $this->dispatch('close-sheet');
        $parts = array_filter([
            $done['songs_added'] + $done['setlists_added'] ? 'added '.$this->count($done['songs_added'], 'song').' and '.$this->count($done['setlists_added'], 'setlist') : null,
            $done['songs_replaced'] + $done['setlists_replaced'] ? 'replaced '.$this->count($done['songs_replaced'], 'song').' and '.$this->count($done['setlists_replaced'], 'setlist') : null,
        ]);
        $this->dispatch('toast', message: 'Restored: '.($parts ? implode(', ', $parts) : 'nothing needed adding'));
    }

    public function cancelRestore(): void
    {
        $this->discard();
        $this->dispatch('close-sheet');
    }

    private function discard(): void
    {
        $this->file?->delete();
        $this->file = null;
        $this->preview = null;
        $this->mode = 'add';
    }

    private function count(int $n, string $noun): string
    {
        return $n.' '.$noun.($n === 1 ? '' : 's');
    }

    public function signOut(): void
    {
        Activity::record('sign-out');
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirectRoute('sign-in');
    }

    public function render()
    {
        return view('livewire.settings.index', [
            'me' => Auth::user(),
            'songCount' => Gate::allows('manage-people') ? Song::count() : 0,
            'setlistCount' => Gate::allows('manage-people') ? Setlist::count() : 0,
        ]);
    }
}
