<div>
    <div class="lt">
        <div class="row" style="gap:10px">
            <a href="{{ route('settings') }}" wire:navigate class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div><h1>People</h1></div>
        </div>
        <button type="button" class="pill acc" data-sheet="invite"><x-ui.icon name="plus" :size="18" />Invite</button>
    </div>

    @if ($pending->isNotEmpty())
        <x-ui.section-header title="Invited" :meta="$pending->count()" />
        <div class="card">
            @foreach ($pending as $inv)
                <div class="opt" wire:key="pending-{{ $inv->id }}" @style(['border-top:0' => $loop->first])>
                    <x-ui.avatar :name="$inv->user->name" color="#33333B" :size="40" />
                    <div class="tx"><b>{{ $inv->user->name }}</b><span>{{ $inv->user->role->label() }} · {{ $inv->user->hasPin() ? 'waiting to make a new PIN' : 'waiting to make a PIN' }}</span></div>
                    <button type="button" class="ib sm" style="background:none;color:var(--t3)" aria-label="New link for {{ $inv->user->name }}" x-on:click="copyLink(() => $wire.newLink({{ $inv->id }}))"
                            data-confirm="Make a new link for {{ $inv->user->name }}? The old link stops working." data-confirm-ok="New link"><x-ui.icon name="link" /></button>
                    <button type="button" class="ib sm" style="background:none;color:var(--t3)" aria-label="Cancel invite for {{ $inv->user->name }}" wire:click="cancelInvite({{ $inv->id }})"><x-ui.icon name="close" /></button>
                </div>
            @endforeach
        </div>
    @endif

    <x-ui.section-header title="Team" :meta="$people->count()" />
    <div class="card">
        @foreach ($people as $p)
            <div class="opt" wire:key="person-{{ $p->id }}" @style(['border-top:0' => $loop->first])>
                <x-ui.avatar :name="$p->name" :color="$p->gradient()" :size="40" />
                <div class="tx"><b>{{ $p->name }}{{ $p->id === $meId ? ' (you)' : '' }}</b><span>{{ $p->instrument }}</span></div>
                <button type="button" class="role" style="margin-left:0" wire:click="setRole({{ $p->id }})" aria-label="Role: {{ $p->role->label() }}. Tap to change">{{ $p->role->label() }}</button>
                @if ($p->id !== $meId)
                    <button type="button" class="ib sm" style="background:none;color:var(--t3)" aria-label="Reset {{ $p->name }}'s PIN" x-on:click="copyLink(() => $wire.resetPin({{ $p->id }}))"
                            data-confirm="Reset {{ $p->name }}'s PIN? Their PIN stops working now, and you get a link to send them to make a new one." data-confirm-ok="Reset PIN"><x-ui.icon name="retry" /></button>
                @else
                    <span style="width:36px;flex:none"></span>
                @endif
            </div>
        @endforeach
    </div>
    <p style="padding:12px 20px 40px;font-size:12.5px;color:var(--t3);line-height:1.5">Admin runs the splitter and manages people. Leader also manages practice tracks and practice lyrics. Editor edits songs and setlists and leads live. Member views, practises and follows live. Tap a role to change it; the arrow resets a forgotten PIN (not your own: ask another Admin). New links are copied for you.</p>

    <x-ui.sheet name="invite" title="Invite someone" sub="They pick their own PIN">
        @if ($link)
            <div wire:key="invite-done">
            <div class="done" style="margin:24px 0 8px">
                <div class="ck"><x-ui.icon name="check" /></div>
                <h3>{{ $resetFor ? "New PIN for {$resetFor}" : 'Invite ready' }}</h3>
                <p>{{ $resetFor ? 'Their old PIN no longer works. Send this link so they can choose a new one.' : 'Send this link. It works once and only for them.' }}</p>
            </div>
            <div class="copied" x-data="{ ok: window.__copiedLink === @js($link) }" x-on:link-copied.window="ok = $event.detail === @js($link)">
                <span x-show="ok"><x-ui.icon name="check" :size="16" />Copied. Paste it in a message to {{ $resetFor ?: 'them' }}.</span>
                <span x-show="!ok">Copy the link and send it to {{ $resetFor ?: 'them' }}.</span>
            </div>
            <div class="field" style="margin-top:10px"><input value="{{ $link }}" readonly aria-label="Invite link" onfocus="this.select()"><button type="button" class="pill" data-copy="{{ $link }}" data-toast="Invite link copied">Copy</button></div>
            <button type="button" class="btn acc" style="margin-top:14px" wire:click="done">Done</button>
            </div>
        @else
            <div wire:key="invite-form">
            <div class="lbl">Name</div>
            <div @class(['field', 'bad' => $errors->has('name')])><input wire:model="name" placeholder="Their first name" aria-label="Name" autocomplete="off"></div>
            @error('name')<div class="errmsg">{{ $message }}</div>@enderror
            <div class="lbl">Role</div>
            <div class="seg">
                @foreach ($roles as $r)
                    <button type="button" @class(['on' => $role === $r->value]) wire:click="$set('role', '{{ $r->value }}')">{{ $r->label() }}</button>
                @endforeach
            </div>
            <button type="button" class="btn acc" style="margin-top:18px" x-on:click="copyLink(() => $wire.invite())">Make invite link</button>
            </div>
        @endif
    </x-ui.sheet>
</div>
