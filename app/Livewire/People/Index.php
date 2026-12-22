<?php

namespace App\Livewire\People;

use App\Support\SampleData;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * People (Admin only, see docs/PLAN.md "Signing in"): add team members by name and send each an
 * invite link, change roles, reset a forgotten PIN. Scaffold: nothing is saved and anyone can open it;
 * the Admin-only policy arrives with auth in Phase 1.
 */
#[Layout('components.layouts.app', ['title' => 'People', 'tabs' => false])]
class Index extends Component
{
    public const ROLES = ['Admin', 'Editor', 'Member'];

    /** @var list<array{name:string, instrument:string, from:string, to:string, role:string}> */
    public array $people = [];

    /** @var list<array{name:string, role:string, link:string}> */
    public array $pending = [];

    public string $name = '';

    public string $role = 'Member';

    /** The invite just made, shown in the sheet so the link can be copied. */
    public ?string $link = null;

    public function mount(): void
    {
        $roles = ['Mark' => 'Admin', 'Ana' => 'Editor', 'Grace' => 'Editor'];
        $this->people = array_map(fn ($p) => [
            'name' => $p['name'], 'instrument' => $p['role'], 'from' => $p['from'], 'to' => $p['to'],
            'role' => $roles[$p['name']] ?? 'Member',
        ], SampleData::team());
    }

    public function invite(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:40'],
            'role' => ['required', 'in:'.implode(',', self::ROLES)],
        ], ['name.required' => 'Type their name.']);

        $name = trim($this->name);
        $taken = collect($this->people)->pluck('name')->merge(collect($this->pending)->pluck('name'))
            ->contains(fn ($n) => Str::lower($n) === Str::lower($name));
        if ($taken) {
            $this->addError('name', "{$name} is already on the list.");

            return;
        }

        $this->link = url('/invite/'.Str::random(24));
        $this->pending[] = ['name' => $name, 'role' => $this->role, 'link' => $this->link];
        $this->reset('name', 'role');
    }

    public function done(): void
    {
        $this->link = null;
        $this->dispatch('close-sheet');
    }

    public function cycleRole(int $index): void
    {
        if (! isset($this->people[$index])) {
            return;
        }
        $next = self::ROLES[(array_search($this->people[$index]['role'], self::ROLES, true) + 1) % count(self::ROLES)];
        $this->people[$index]['role'] = $next;
    }

    public function resetPin(int $index): void
    {
        if (isset($this->people[$index])) {
            $this->dispatch('toast', message: "{$this->people[$index]['name']} will choose a new PIN. Nothing is saved yet (scaffold).");
        }
    }

    public function cancelInvite(int $index): void
    {
        if (isset($this->pending[$index])) {
            array_splice($this->pending, $index, 1);
        }
    }

    public function render()
    {
        return view('livewire.people.index');
    }
}
