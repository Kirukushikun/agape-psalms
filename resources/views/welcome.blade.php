<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0A0A0C">
    <meta name="description" content="The songbook and practice app for your worship team. Chords in any key, setlists for Sunday, practice tracks for every part, and a live view the whole band follows.">
    <meta property="og:title" content="Agape Psalms · the worship team's songbook">
    <meta property="og:description" content="Chords in any key, setlists for Sunday, practice tracks for every part, and a live view the whole band follows.">
    <meta property="og:image" content="{{ url('/img/screens/chart.jpg') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Agape Psalms · the worship team's songbook</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/img/icon-192.png">
    @vite(['resources/css/app.css', 'resources/css/welcome.css', 'resources/js/welcome.js'])
</head>
<body class="wl">
    @include('partials.icons')

    <header class="wl-top">
        <div class="wl-wrap wl-bar">
            <a href="{{ route('welcome') }}" class="wm" aria-label="Agape Psalms"></a>
            <nav class="wl-links" aria-label="Page">
                <a href="#songbook">Features</a>
                <a href="#live">Live</a>
                <a href="#install">Install</a>
            </nav>
            <a href="{{ route('sign-in') }}" class="wl-btn wl-ghost sm">Sign in</a>
        </div>
    </header>

    {{-- Hero --}}
    <section class="wl-hero">
        <div class="wl-glow" aria-hidden="true"></div>
        <div class="wl-wrap wl-hero-in">
            <div class="wl-copy">
                <div class="wl-eye">For worship teams</div>
                <h1>Every song.<br>Every key.<br><span>Every Sunday.</span></h1>
                <p class="wl-lead">The songbook your whole team carries in their pocket. Chords in any key, setlists ready for Sunday, practice tracks for every part, and a live view that keeps the band on the same verse.</p>
                <div class="wl-cta">
                    <button type="button" class="wl-btn acc" data-install><svg class="i"><use href="#upload"/></svg><span data-install-label>Install the app</span></button>
                    <a href="{{ route('sign-in') }}" class="wl-btn wl-ghost">Open in browser <svg class="i"><use href="#chr"/></svg></a>
                    <button type="button" class="wl-btn wl-ghost wl-howto" data-howto hidden>How to add on iPhone <svg class="i"><use href="#chr"/></svg></button>
                </div>
                <p class="wl-fine">Works on iPhone, Android and computer. No app store needed.</p>
            </div>
            <div class="wl-stage" aria-hidden="true">
                <x-wl.phone class="back" src="/img/screens/chart.jpg" :lazy="false" />
                <x-wl.phone class="front" src="/img/screens/library.jpg" :lazy="false" />
                <div class="wl-chip c1"><span class="dot"></span>Live · Sunday service</div>
                <div class="wl-chip c2"><b>G</b> → <b>A</b> &nbsp;transposed</div>
            </div>
        </div>
    </section>

    {{-- Proof strip --}}
    <section class="wl-strip">
        <div class="wl-wrap wl-strip-in">
            <div><b>12</b><span>keys, one tap each</span></div>
            <div><b>6</b><span>practice parts per song</span></div>
            <div><b>1</b><span>leader, whole band in step</span></div>
            <div><b>0</b><span>signal needed for a saved setlist</span></div>
        </div>
    </section>

    {{-- Feature: songbook --}}
    <section class="wl-feat" id="songbook">
        <div class="wl-wrap wl-row">
            <div class="wl-copy">
                <div class="wl-eye"><svg class="i"><use href="#doc"/></svg>Songbook</div>
                <h2>Chords above every word, in the key you sing it.</h2>
                <p>Open any song and the chart is ready: sections marked, chords sitting right over the syllable. Change the key or add a capo and every chord follows.</p>
                <ul class="wl-list">
                    <li><svg class="i"><use href="#check"/></svg>Transpose and capo, saved per person</li>
                    <li><svg class="i"><use href="#check"/></svg>Hands-free auto-scroll that marks the line you're on</li>
                    <li><svg class="i"><use href="#check"/></svg>Find a song by any line of its lyrics</li>
                    <li><svg class="i"><use href="#check"/></svg>Each leader's key remembered for every song</li>
                </ul>
            </div>
            <div class="wl-chart wl-ui" data-transpose aria-label="A song chart whose chords change as the key changes" role="img">
                <div class="whd">
                    <div class="wttl"><b>Amazing Grace</b><span>John Newton · 3/4 · 72 bpm</span></div>
                    <div class="wkey"><svg class="i"><use href="#minus"/></svg><span>Key <b data-key>G</b></span><svg class="i"><use href="#plus"/></svg></div>
                </div>
                <div class="wsec">Verse 1</div>
                <p class="wln"><span class="wch" data-c="G">A</span>mazing <span class="wch" data-c="G7">grace!</span> How <span class="wch" data-c="C">sweet</span> the <span class="wch" data-c="G">sound</span></p>
                <p class="wln">That <span class="wch" data-c="G">saved</span> a <span class="wch" data-c="Em">wretch</span> like <span class="wch" data-c="D">me!</span></p>
                <p class="wln">I <span class="wch" data-c="G">once</span> was <span class="wch" data-c="G7">lost,</span> but <span class="wch" data-c="C">now</span> am <span class="wch" data-c="G">found,</span></p>
                <p class="wln">Was <span class="wch" data-c="Em">blind,</span> but <span class="wch" data-c="D">now</span> I <span class="wch" data-c="G">see.</span></p>
                <div class="wft"><span class="wwho"><i style="--c:#7CC4FF">AN</i>Ana leads in <b data-key>G</b></span><span class="wcapo">Capo 0</span></div>
            </div>
        </div>
    </section>

    {{-- Feature: setlists --}}
    <section class="wl-feat alt" id="setlists">
        <div class="wl-wrap wl-row flip">
            <div class="wl-copy">
                <div class="wl-eye"><svg class="i"><use href="#list"/></svg>Setlists</div>
                <h2>Sunday, planned before Sunday.</h2>
                <p>Build the service order, pick who's leading, and everyone sees the same list in the right keys. Swipe from song to song on the day.</p>
                <ul class="wl-list">
                    <li><svg class="i"><use href="#check"/></svg>Songs in the leader's key, automatically</li>
                    <li><svg class="i"><use href="#check"/></svg>Transition notes between songs</li>
                    <li><svg class="i"><use href="#check"/></svg>Keep a setlist on your phone for the no-signal sanctuary</li>
                </ul>
            </div>
            <div class="wl-pair">
                <x-wl.phone src="/img/screens/setlists.jpg" alt="The setlists screen" />
                <x-wl.phone class="lift" src="/img/screens/setlist-song.jpg" alt="A song inside a setlist" />
            </div>
        </div>
    </section>

    {{-- Feature: practice --}}
    <section class="wl-feat" id="practice">
        <div class="wl-wrap wl-row">
            <div class="wl-copy">
                <div class="wl-eye"><svg class="i"><use href="#wave"/></svg>Practice</div>
                <h2>Hear your part. Mute the rest.</h2>
                <p>Every song can come with six separate tracks. Turn up the bass, solo the vocals, slow it down without changing the pitch, and loop the bridge until it's in your hands.</p>
                <ul class="wl-list">
                    <li><svg class="i"><use href="#check"/></svg>Speed and key change, independently</li>
                    <li><svg class="i"><use href="#check"/></svg>Loop any section, with a click track</li>
                    <li><svg class="i"><use href="#check"/></svg>Lyrics that light up line by line</li>
                    <li><svg class="i"><use href="#check"/></svg>Request tracks from your phone; the church computer splits the song for you</li>
                </ul>
            </div>
            <div class="wl-deck" aria-label="The practice player: lyrics that light up line by line, a mixer for the six parts, and a section loop" role="img">
                <div class="wl-lyr wl-ui" data-lyrics>
                    <div class="wsec">Verse 1</div>
                    <p class="wln on"><span class="wch" data-c="G">A</span>mazing <span class="wch" data-c="G7">grace!</span> How <span class="wch" data-c="C">sweet</span> the <span class="wch" data-c="G">sound</span></p>
                    <p class="wln">That <span class="wch" data-c="G">saved</span> a <span class="wch" data-c="Em">wretch</span> like <span class="wch" data-c="D">me!</span></p>
                    <p class="wln">I <span class="wch" data-c="G">once</span> was <span class="wch" data-c="G7">lost,</span> but <span class="wch" data-c="C">now</span> am <span class="wch" data-c="G">found,</span></p>
                    <p class="wln">Was <span class="wch" data-c="Em">blind,</span> but <span class="wch" data-c="D">now</span> I <span class="wch" data-c="G">see.</span></p>
                </div>
                <div class="wl-mix wl-ui">
                    <div class="whd"><b>Stems</b><span>Reset</span></div>
                    <div class="wrow" style="--c:#C9F36A;--v:74%"><span class="wic"><svg class="i"><use href="#mic"/></svg></span><span class="wn">Vocals</span><span class="wsl"><i></i></span><span class="wms">M</span><span class="wms">S</span></div>
                    <div class="wrow mute" style="--c:#7CC4FF;--v:60%"><span class="wic"><svg class="i"><use href="#drum"/></svg></span><span class="wn">Drums</span><span class="wsl"><i></i></span><span class="wms on">M</span><span class="wms">S</span></div>
                    <div class="wrow" style="--c:#B49CFF;--v:88%"><span class="wic"><svg class="i"><use href="#bass"/></svg></span><span class="wn">Bass</span><span class="wsl"><i></i></span><span class="wms">M</span><span class="wms">S</span></div>
                    <div class="wrow" style="--c:#FFC46B;--v:52%"><span class="wic"><svg class="i"><use href="#guitar"/></svg></span><span class="wn">Guitar</span><span class="wsl"><i></i></span><span class="wms">M</span><span class="wms">S</span></div>
                    <div class="wrow" style="--c:#6BF0C8;--v:66%"><span class="wic"><svg class="i"><use href="#piano"/></svg></span><span class="wn">Piano</span><span class="wsl"><i></i></span><span class="wms">M</span><span class="wms">S</span></div>
                    <div class="wrow" style="--c:#FF8F8F;--v:40%"><span class="wic"><svg class="i"><use href="#spark"/></svg></span><span class="wn">Other</span><span class="wsl"><i></i></span><span class="wms">M</span><span class="wms">S</span></div>
                </div>
                <div class="wl-tp wl-ui">
                    <div class="wsegs"><span class="on"><i></i></span><span></span><span></span></div>
                    <div class="wlbl"><span>V1</span><span>V2</span><span>V3</span></div>
                    <div class="wctl">
                        <span class="wsp">Speed <b>85%</b></span>
                        <span class="wplay"><svg class="i"><use href="#play"/></svg></span>
                        <span class="wlp"><svg class="i"><use href="#loop"/></svg>Verse 1</span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Feature: live --}}
    <section class="wl-feat alt" id="live">
        <div class="wl-wrap wl-center">
            <div class="wl-eye"><svg class="i"><use href="#spark"/></svg>Live mode</div>
            <h2>One leader. The whole band on the same verse.</h2>
            <p class="wl-sub">The leader taps the next section and every phone on stage moves with them. No shouting "bridge!" over the drums.</p>
            <div class="wl-live" data-live aria-label="The leader moves to the next verse and the band's screen follows" role="img">
                <div class="wl-lv wl-ui">
                    <div class="wtop"><span class="wrole">Leader</span><span class="wbadge"><i></i>Live</span></div>
                    <div class="whd"><b>Holy, Holy, Holy</b><span>6 following · Sunday service</span></div>
                    <div class="wbody">
                        <div class="wsc on"><div class="wsec">Verse 1</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Lord</span> God <span class="wch" data-c="D">Almighty!</span></p></div>
                        <div class="wsc"><div class="wsec">Verse 2</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">All</span> the <span class="wch" data-c="D">saints</span> adore Thee,</p></div>
                        <div class="wsc"><div class="wsec">Verse 3</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Though</span> the <span class="wch" data-c="D">darkness</span> hide Thee,</p></div>
                        <div class="wsc"><div class="wsec">Verse 4</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Merciful</span> and <span class="wch" data-c="D">mighty!</span></p></div>
                    </div>
                    <div class="wdock"><span class="on">V1</span><span>V2</span><span>V3</span><span>V4</span></div>
                </div>
                <div class="wl-sync" aria-hidden="true"><span></span><span></span><span></span></div>
                <div class="wl-lv wl-ui band">
                    <div class="wtop"><span class="wrole">Band</span><span class="wbadge"><i></i>Live</span></div>
                    <div class="whd"><b>Holy, Holy, Holy</b><span>Sunday service · song 2 of 4</span></div>
                    <div class="wbody">
                        <div class="wsc on"><div class="wsec">Verse 1</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Lord</span> God <span class="wch" data-c="D">Almighty!</span></p></div>
                        <div class="wsc"><div class="wsec">Verse 2</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">All</span> the <span class="wch" data-c="D">saints</span> adore Thee,</p></div>
                        <div class="wsc"><div class="wsec">Verse 3</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Though</span> the <span class="wch" data-c="D">darkness</span> hide Thee,</p></div>
                        <div class="wsc"><div class="wsec">Verse 4</div><p class="wln"><span class="wch" data-c="D">Holy,</span> holy, <span class="wch" data-c="Bm">holy!</span> <span class="wch" data-c="G">Merciful</span> and <span class="wch" data-c="D">mighty!</span></p></div>
                    </div>
                    <div class="wfol"><i>MA</i><span><b>Following Mark</b><small>Now on <em data-now>Verse 1</em></small></span><span class="wleave">Leave</span></div>
                </div>
            </div>
        </div>
    </section>

    {{-- Small features --}}
    <section class="wl-grid-sec">
        <div class="wl-wrap">
            <h2 class="wl-h2c">Made for the way teams actually work.</h2>
            <div class="wl-grid">
                <div class="wl-card"><span class="ic" style="--c:#C9F36A"><svg class="i"><use href="#user"/></svg></span><b>Sign in with a PIN</b><p>Pick your name, tap four digits. No passwords to forget on a Sunday morning.</p></div>
                <div class="wl-card"><span class="ic" style="--c:#7CC4FF"><svg class="i"><use href="#cloud"/></svg></span><b>Works without signal</b><p>Keep the week's setlist on your phone and it opens even in airplane mode.</p></div>
                <div class="wl-card"><span class="ic" style="--c:#B49CFF"><svg class="i"><use href="#edit"/></svg></span><b>Editors keep it tidy</b><p>Editors write and fix charts. Everyone else reads, practises and follows.</p></div>
                <div class="wl-card"><span class="ic" style="--c:#FFC46B"><svg class="i"><use href="#search"/></svg></span><b>Search by lyric</b><p>Remember a line but not the title? Type it and the song comes up.</p></div>
                <div class="wl-card"><span class="ic" style="--c:#FF9AC1"><svg class="i"><use href="#upload"/></svg></span><b>ChordPro in and out</b><p>Bring charts in from other apps and export them back out any time.</p></div>
                <div class="wl-card"><span class="ic" style="--c:#A0A0AB"><svg class="i"><use href="#text"/></svg></span><b>Readable on stage</b><p>Dark by design, large text on demand, nothing to tap by accident.</p></div>
            </div>
        </div>
    </section>

    {{-- Install --}}
    <section class="wl-install" id="install">
        <div class="wl-wrap">
            <div class="wl-panel">
                <img src="/img/icon-192.png" alt="" class="wl-appicon" width="88" height="88">
                <h2>Put it on your home screen.</h2>
                <p class="wl-sub">Agape Psalms installs straight from the browser. It opens full screen like any app and updates itself.</p>
                <button type="button" class="wl-btn acc lg" data-install><svg class="i"><use href="#upload"/></svg><span data-install-label>Install the app</span></button>
                <button type="button" class="wl-btn wl-ghost lg wl-howto" data-howto hidden style="margin-top:12px">Show me how on iPhone</button>
                <p class="wl-fine" data-install-note hidden></p>
                <div class="wl-steps">
                    <div class="wl-step" data-os="ios"><b>iPhone &amp; iPad</b><ol><li>Open this page in <strong>Safari</strong></li><li>Tap <strong>Share</strong></li><li>Tap <strong>Add to Home Screen</strong></li></ol></div>
                    <div class="wl-step" data-os="android"><b>Android</b><ol><li>Open this page in <strong>Chrome</strong></li><li>Tap <strong>Install the app</strong> above</li><li>Or menu ⋮ → <strong>Install app</strong></li></ol></div>
                    <div class="wl-step" data-os="desktop"><b>Computer</b><ol><li>Open in <strong>Chrome</strong> or <strong>Edge</strong></li><li>Click <strong>Install the app</strong> above</li><li>Or the install icon in the address bar</li></ol></div>
                </div>
            </div>
        </div>
    </section>

    <footer class="wl-foot">
        <div class="wl-wrap wl-foot-in">
            <span class="wm" aria-label="Agape Psalms"></span>
            <span>Made for the Agape music team.</span>
            <a href="{{ route('sign-in') }}">Sign in</a>
        </div>
    </footer>

    {{-- iPhone: there is no install prompt, so show how --}}
    <div class="wl-sheet" id="iosSheet" hidden>
        <div class="wl-sheet-in" role="dialog" aria-modal="true" aria-labelledby="iosT">
            <h3 id="iosT">Install on iPhone</h3>
            <p class="tip" id="iosTip" hidden></p>
            <ol>
                <li>Tap the <strong>Share</strong> button <span id="iosShare">in Safari's toolbar</span></li>
                <li>Scroll and tap <strong>Add to Home Screen</strong></li>
                <li>Tap <strong>Add</strong></li>
            </ol>
            <button type="button" class="wl-btn wl-ghost" id="iosCopy" hidden>Copy the link</button>
            <button type="button" class="wl-btn acc" data-close>Got it</button>
        </div>
    </div>
</body>
</html>
