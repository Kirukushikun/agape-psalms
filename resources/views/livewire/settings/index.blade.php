<div>
    <div class="lt">
        <div class="row" style="gap:10px">
            <a href="{{ route('library') }}" wire:navigate class="ib sm" aria-label="Back"><x-ui.icon name="chl" /></a>
            <div><div class="eyebrow"><span class="wm" role="img" aria-label="Agape Psalms" style="height:12px;opacity:.85"></span></div><h1>Settings</h1></div>
        </div>
    </div>

    <div class="card" style="margin-top:6px">
        <div class="top">
            <x-ui.avatar :name="$me->name" :color="$me->gradient()" :size="54" />
            <div style="flex:1"><h2>{{ $me->name }}</h2><p>{{ $me->instrument }} · signed in on this phone</p></div>
            <x-ui.role-badge :role="$me->role->label()" />
        </div>
        <div class="opt">
            <x-ui.icon name="user" style="color:var(--acc)" />
            <div class="tx"><b>Your PIN</b><span>If you forget it, a leader can reset it</span></div>
            <button type="button" class="pill" data-toast="Changing your PIN isn't built yet (scaffold)">Change</button>
        </div>
    </div>

    <x-ui.section-header title="When you open a song" />
    <div class="card">
        <div class="opt" style="border-top:0">
            <x-ui.icon name="text" style="color:var(--acc)" />
            <div class="tx"><b>Text size</b><span>How big charts start out</span></div>
            <div class="seg" style="width:132px">
                @foreach (['S', 'M', 'L'] as $s)
                    <button type="button" @class(['on' => $textSize === $s]) wire:click="setTextSize('{{ $s }}')">{{ $s }}</button>
                @endforeach
            </div>
        </div>
        <div class="opt">
            <x-ui.icon name="music" style="color:var(--acc)" />
            <div class="tx"><b>Capo</b><span>Your own starting capo on shared songs</span></div>
            <div class="stp">
                <button type="button" wire:click="capoDown" aria-label="Capo down"><x-ui.icon name="minus" /></button>
                <div class="v"><b>{{ $capo }}</b></div>
                <button type="button" wire:click="capoUp" aria-label="Capo up"><x-ui.icon name="plus" /></button>
            </div>
        </div>
    </div>

    @can('manage-people')
    <x-ui.section-header title="Team" />
    <div class="card">
        <a class="opt" style="border-top:0;color:inherit;text-decoration:none" href="{{ route('people') }}" wire:navigate>
            <x-ui.icon name="user" style="color:var(--acc)" />
            <div class="tx"><b>People</b><span>Invite, roles and PIN resets · admins only</span></div>
            <x-ui.icon name="chr" style="color:var(--t3)" />
        </a>
    </div>
    @endcan

    <div style="padding:24px 20px 40px">
        <button type="button" class="btn" style="color:var(--red);width:100%;height:48px;margin:0" x-data x-on:click="window.apOffline?.clear()" wire:click="signOut">Sign out of this phone</button>
        <p style="text-align:center;font-size:12.5px;color:var(--t3);margin:12px 0 0">Nothing here is saved yet (scaffold).</p>
    </div>
</div>
