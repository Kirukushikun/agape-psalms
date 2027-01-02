<?php

namespace App\Livewire\Settings;

use App\Enums\RequestStatus;
use App\Exceptions\InvalidBackup;
use App\Models\Activity;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use App\Services\Backup;
use App\Services\BackupArchive;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Settings: who you are, your PIN, your own defaults (text size and keep-awake live on the phone; the starting capo is saved), sign out. */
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

    /** My starting capo: what a song opens with until I set a capo on it. */
    public int $capo = 0;

    /** Change PIN: what was typed (never kept after saving). */
    public string $pinNow = '';

    public string $pinNew = '';

    public string $pinAgain = '';

    public function mount(): void
    {
        $this->capo = (int) Auth::user()->default_capo;
    }

    public function setTextSize(string $size): void
    {
        if (in_array($size, ['S', 'M', 'L'], true)) {
            $this->textSize = $size;
        }
    }

    public function capoUp(): void
    {
        $this->saveCapo($this->capo + 1);
    }

    public function capoDown(): void
    {
        $this->saveCapo($this->capo - 1);
    }

    private function saveCapo(int $capo): void
    {
        $this->capo = max(0, min(7, $capo));
        Auth::user()->forceFill(['default_capo' => $this->capo])->save();
    }

    /** Change my own PIN: the current one first (wrong tries are limited, as at sign-in), then the new one twice. */
    public function changePin(): void
    {
        $this->resetErrorBag();
        $me = Auth::user();
        $key = "pin:change:{$me->id}";
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('pinNow', 'Too many wrong tries. Wait '.RateLimiter::availableIn($key).' seconds.');

            return;
        }
        if (! $me->hasPin() || ! Hash::check($this->pinNow, $me->pin_hash)) {
            RateLimiter::hit($key, 60);
            $this->addError('pinNow', "That isn't your current PIN.");

            return;
        }
        if (! preg_match('/^\d{4,6}$/', $this->pinNew)) {
            $this->addError('pinNew', 'Use 4 to 6 numbers.');

            return;
        }
        if ($this->pinNew !== $this->pinAgain) {
            $this->addError('pinAgain', "The two new PINs don't match.");

            return;
        }
        if ($this->pinNew === $this->pinNow) {
            $this->addError('pinNew', 'That is the PIN you have now.');

            return;
        }

        RateLimiter::clear($key);
        $me->forceFill(['pin_hash' => Hash::make($this->pinNew)])->save();
        Activity::record('pin.changed', $me, userId: $me->id);
        $this->reset('pinNow', 'pinNew', 'pinAgain');
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'PIN changed. Use the new one next time you sign in.');
    }

    public function cancelPin(): void
    {
        $this->reset('pinNow', 'pinNew', 'pinAgain');
        $this->resetErrorBag();
    }

    /** A backup file was chosen: read it, say what is in it, ask before touching anything. */
    public function updatedFile(BackupArchive $archive): void
    {
        Gate::authorize('manage-people');

        $this->preview = null;
        $this->mode = 'add';
        try {
            $this->validateOnly('file', ['file' => ['required', 'file', 'max:2097152']], ['file.max' => 'That file is too big to restore here (2 GB).', 'file.uploaded' => 'The file did not upload. It may be bigger than this server allows; restore it from the server with: php artisan backup:restore']);
            [$data, $zip] = $archive->read($this->file->getRealPath());
            $this->preview = app(Backup::class)->preview($data, hasAudio: $zip !== null);
            $zip?->close();
            $this->dispatch('open-sheet', name: 'restore');
        } catch (InvalidBackup $e) {
            $this->discard();
            $this->dispatch('toast', message: $e->getMessage());
        } catch (ValidationException $e) {
            $this->discard();
            $this->dispatch('toast', message: $e->validator->errors()->first());
        }
    }

    public function restore(BackupArchive $archive): void
    {
        Gate::authorize('manage-people');

        if (! $this->file) {
            return;
        }
        set_time_limit(0);   // copying audio can take a while
        $zip = null;
        try {
            [$data, $zip] = $archive->read($this->file->getRealPath());
            $done = app(Backup::class)->restore($data, $this->mode === 'replace', zip: $zip);
        } catch (InvalidBackup $e) {
            $this->discard();
            $this->dispatch('close-sheet');
            $this->dispatch('toast', message: $e->getMessage());

            return;
        } finally {
            $zip?->close();
        }

        $this->discard();
        $this->dispatch('close-sheet');
        $parts = array_filter([
            $done['songs_added'] + $done['setlists_added'] ? 'added '.$this->count($done['songs_added'], 'song').' and '.$this->count($done['setlists_added'], 'setlist') : null,
            $done['songs_replaced'] + $done['setlists_replaced'] ? 'replaced '.$this->count($done['songs_replaced'], 'song').' and '.$this->count($done['setlists_replaced'], 'setlist') : null,
            $done['tracks_added'] + $done['tracks_replaced'] ? $this->count($done['tracks_added'] + $done['tracks_replaced'], 'practice track set') : null,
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
            'zipOk' => BackupArchive::available(),
            'trackSets' => Gate::allows('manage-people') ? SongRequest::where('status', RequestStatus::Ready)->count() : 0,
            'trackBytes' => Gate::allows('manage-people') ? (int) Track::sum('size') : 0,
        ]);
    }
}
