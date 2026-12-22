<?php

namespace App\Livewire\Settings;

use App\Models\Activity;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Settings: who you are, your own defaults, sign out. Scaffold: nothing is saved. */
#[Layout('components.layouts.app', ['title' => 'Settings', 'tabs' => false])]
class Index extends Component
{
    public string $textSize = 'M';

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
        return view('livewire.settings.index', ['me' => Auth::user()]);
    }
}
