# UI scaffold checklist — Agape Psalms

Stage 2 of the Development Playbook: port `Agape Psalms UI v2.html` into Laravel + Livewire as **pure UI with hardcoded sample data**. No database, no auth. The mockup is the contract.

**Rules**

- One step per working session. Each step ends with the app navigable in the browser.
- Sample data matches the mockup exactly (songs, setlist, team names) so screens can be compared by eye.
- Stateless pieces are plain Blade components; only pieces with real state become Livewire components. Promote later, never preemptively.
- Any button that would write data shows a **toast saying nothing is saved**. Never fake success silently.
- Every transition the mockup shows has a visible control.
- Role-specific views are separate components (operator vs follower).
- Verify each step mechanically: hit every new route, check key content strings, click the interactive bits at 390×844.
- Leave each step **staged for review**. Offer the commit message `feat: Step N - …` and don't commit until asked.
- Keep the mockup's `<!-- mockup only -->` things (screen switcher, demo PIN `1234`) out of the port.
- Record deviations here as *(actual: …)*.

Branch: `design/ui-v2-mockup` holds the mockup. Start the scaffold on its own branch, for example `scaffold/ui`.

---

## Step 0 — Shell
- [x] Branch `scaffold/ui` *(actual: cut from `design/ui-v2-mockup`, not `main`, so the mockup, docs and uncommitted sign-in/logo work came along)*.
- [x] Layout (`components/layouts/app.blade.php`): dark theme tokens as CSS variables (`--bg`, `--s1`–`--s3`, `--t1`–`--t3`, `--acc`, `--accInk`, `--red`, `--amber`, `--line`, `--line2`) and the section colours.
- [x] Phone frame is **not** ported; the app is full screen with the same 390 px max design width on phones.
- [x] Icon sprite as a Blade partial (`partials/icons.blade.php`, 37 symbols copied from the mockup) (`<use href="#id">`).
- [x] The wordmark (`public/img/wordmark.png`, 47 KB, extracted from the mockup's embedded copy, used by `.wm`): `public/AgapePsalms.png` (use a scaled copy rather than the 1 MB original; the mockup's is 1543×151).
- [x] Bottom navigation, safe-area padding *(actual: the mockup has no tab bar, only a mini player; added a minimal Library / Setlists / Tracks bar so the routes are reachable. Revisit when Step 3 ports the library)*.
- [x] All routes from the mapping table stubbed and returning 200 (`routes/web.php`; `tests/Feature/ScaffoldRoutesTest.php`, 17 tests passing). *(actual: live uses `/live/operator` and `/live/follower` stubs; the real `/live/{session}` route comes with Phase 5.)*
- [x] PWA basics stubbed: manifest (`public/manifest.webmanifest`). *(actual: **icons were missing at first and were added in the Final step**; the wordmark is not square, so a proper app icon needs designing. The service worker comes in Phase 4.)*

## Step 1 — Shared components
- [x] Toast: `window.toast()` and `data-toast="…"` on any button (`resources/js/app.js`, document-level delegation).
- [x] Bottom sheet (`x-ui.sheet`; open with `data-sheet="name"` or the `open-sheet` event; Esc and backdrop close). Alpine, which Livewire bundles.
- [x] Buttons: `x-ui.icon-button`, `x-ui.button` (pill), `x-ui.tag`, `x-ui.chip`, `x-ui.avatar`, `x-ui.role-badge`, `x-ui.section-header`, `x-ui.segmented`.
- [x] `x-ui.range` (slider with fill) and `x-ui.seek` (sections by length and type, static; dragging comes in Step 9).
- [x] `x-ui.progress-line` for the setlist.
- [x] Chords: `x-ui.chord`, `x-ui.chord-key`, `x-ui.chord-palette` (two rows, scrolls on the third); `x-ui.pin-pad` and `x-ui.pin-dots` (the pad emits `pin-key`).
- [x] `x-ui.empty` empty state; `x-ui.icon`.
- Styles are in `resources/css/components.css`, copied from the mockup. A gallery at `/scaffold/components` (not routed in production) shows them all; a test asserts each renders.
- *(actual: the interactive parts of the chord editor (drag, slice, stacking), the seek drag and the real transport are not shared components yet. They are built with their screens in Steps 5, 9 and 11, so nothing is promoted before it has behaviour.)*

## Step 2 — Sign in and invite (00, 00b)
- [x] Names grid, PIN pad, dots, wrong-PIN message ("Wrong PIN · N tries left"), lockout after 5 ("Too many tries · wait 30 seconds").
- [x] Invite: make a PIN (4 to 6 digits), confirm it, mismatch message and restart, "You're in".
- [x] Stub sign-in accepts the demo PIN `1234`, with no real session.
- Built as two Livewire components (`App\Livewire\Auth\SignIn`, `AcceptInvite`). The PIN is typed client-side (Alpine) and sent once when complete, which is how the real version will work too. Sample team lives in `App\Support\SampleData` (becomes the seeder). Styles in `resources/css/auth.css`.
- *(actual: after a right PIN, or "Open the songbook" on the invite, the app goes to the Library; the mockup only reset the screen. Lockout is a counter on the component, not a real rate limiter; that arrives in Phase 1.)*

## Step 3 — Library (01)
- [x] Song list grouped by letter with sticky letter headers, A–Z jump sheet (dimmed letters have no songs), live search (title and artist; hides the "Next up" card while searching), empty state.
- [x] Add-song button shows the "nothing saved" toast; profile button goes to Settings.
- [x] Wordmark in the eyebrow; "Next up" card; mini player (links to Practice).
- `App\Livewire\Library\Index`, `x-ui.art` (generated artwork), sample songs and setlist in `SampleData` (the 19 songs and Sunday's four, as in the mockup). Styles in `resources/css/library.css`.
- *(actual: the mockup has no group-by-artist toggle, although PLAN.md lists one, so it is not built. The search box says "lyrics" like the mockup, but the sample data has no lyrics to search yet.)*

## Step 4 — Song chart (02, 02b)
- [x] Chart with sections, chords over lyrics, text size (Aa cycles 16/19/22 px), auto-scroll (stops on touch or wheel).
- [x] Key and capo steppers. Key up/down transposes the chart; capo shows easier shapes (the chart moves down by the capo, the key stays the sounding key); capo 0–7.
- [x] ⋯ menu: Leader keys, Add to setlist, Request practice tracks, Search on Ultimate Guitar (a real link that opens in a new tab), Export ChordPro, Delete song; write actions show the "nothing saved" toast.
- [x] Leader keys sheet (Original, Ana, Ben, Joy, Mark with last used): choosing one moves the whole chart, shows "· Joy's key" and closes the sheet; "Save current key" toasts.
- [x] **Go live** links to the operator stub; Edit links to the editor; Practice links to practice.
- `App\Services\Chords` (ChordPro parse, transpose, key spelling) is real code with tests and survives into the real build. `App\Livewire\Songs\Show`, styles in `resources/css/chart.css`.
- *(actual: every sample song shows Amazing Grace's words, written in G, with its own title, artist and original key (D, D, G, C for the setlist songs, G otherwise). The mockup's "now" line marker belongs to live mode and is not here.)*

## Step 5 — Chart editor (03)
- [x] Visual mode: chord palette (two rows, scrolls on the third), tap to stack (`G - Am - Bm`), drag onto a letter with the glowing slice, double-tap removes, arrows move a chord, trash clears, check button saves ("Saved" toast).
- [x] Sections mode: the seven section buttons (Intro, Verse, Pre-chorus, Chorus, Bridge, Tag, Outro), drag between lines with the horizontal slice, markers can't jump their neighbours, verses auto-number, double-tap removes.
- [x] Chord lines for empty sections: "+ Add chords", tap or drag chords, stack, reorder with arrows.
- [x] Built as a shared module, `resources/js/chord-editor.js` (`makeEditor`), exposed as `window.ChordEditor`, which Step 11 reuses with `timing: true`. Styles in `resources/css/editor.css` (the timing styles are already in it). Page: `SongEditorController` and `songs/edit.blade.php`.
- [x] Cancel goes back to the chart; Done toasts "not saved yet" and goes back.
- *(actual: the editor JS is the mockup's, ported unchanged, rather than rewritten as Livewire. It is pure client-side interaction (drag, slice, long gestures) where server round trips would not work. The chord palette is still the mockup's fixed G set; making it follow the song's key is for Phase 2. The ChordPro tab is a stub: its button shows a toast.)*

## Step 6 — Setlists (04)
- [x] Upcoming / Past tabs (Past shows an empty state), the Sunday service card with date block, "Keep on this phone" switch, the four songs with art, key and a drag handle, "Add a song", and the Later cards.
- [x] **Reordering works** with Livewire's `wire:sort` (drag the handle). The order is kept in the session by `App\Support\SampleSetlist`, so Step 7 (transitions re-resolve when the order changes) reads the same order.
- [x] Song titles link to the setlist song screen (`/setlists/1/{position}`); "Later" cards link to stub positions.
- `App\Livewire\Setlists\Index`, styles in `resources/css/setlists.css`.
- *(actual: New setlist, the card's ⋯ and Add a song only show the "nothing saved" toast. The switch is component state only; real offline storage is Phase 4.)*

## Step 7 — Setlist song and transitions (04b)
- [x] Normal chart with the usual top actions (back, Go live, Aa, auto-scroll, edit, ⋯, Key/Capo dock, Practice). Aa, auto-scroll, ⋯ and the dock steppers toast "comes later" here; they work on the song chart (Step 4).
- [x] Segmented progress line (current song lime), swipe left = next and right = previous with the slide animation and the neighbour "peek", "Next · song" pill, rubber-band at both ends, the URL follows (`/setlists/1/3`).
- [x] "+ ADD TRANSITION" header opens the sheet: From (chord picker with the last chord marked "last"), Into (a section of the next song, with its first chord), the four suggestions (Direct, Dominant, ii–V, Sus lift) with a live preview of each, and "Your own" chords.
- [x] Saved state: `TRANSITION ✎`, `D - D7 - G`, "into X · Section". Edit pencil reopens the sheet; the trash button removes it.
- [x] **Re-resolution:** what is saved is the From chord, the section name and the style. Reorder the setlist and the chords are worked out again for whatever song is now next; a missing section falls back to the first with a warning; custom chords get "Written for X in Y. Check it still fits." (Verified in a browser run after dragging songs on the Setlists screen.)
- `App\Services\TransitionResolver` is real, unit-tested code (10 tests) that survives into the real build. `App\Livewire\Setlists\Show`, `resources/js/setlist-swipe.js` (Alpine), `resources/css/slsong.css`. Saved transitions live in the session, keyed by slot, as a stand-in for the `setlist_transitions` table.
- Also added: a real chart for each of the four setlist songs, each written in its own key (`SampleData::charts()`), used by the song chart and the editor too; the shared `x-chart` component; `SampleSetlist::withCharts()`.
- *(actual: the mockup's key and capo steppers did nothing on this screen either. Transition chords stay fixed to the song's own key; whether they should follow each person's key and capo is still an open question in PLAN.md. Setlists 2 and 3 reuse the four sample songs.)*

## Step 8 — Tracks and new split (05, 06)
- [x] Track list: the "Splitting now" card (62% ring, six stems with done/working states), Needs attention (Failed with reason, Upload file, Try again), In line (Waiting), Ready (with Practice links).
- [x] New split sheet: song (required, with a tick), optional artist, Upload file / YouTube link switch, the drop zone, "You'll get 6 stems", Add to queue. It is a sheet, not a page; `/tracks/new` opens it on load.
- [x] Real behaviour with component state: Add to queue validates (title required; a YouTube link must be a link), refuses a song that is **already requested or split** and says where it is (a PLAN.md rule), appends to In line and toasts. Try again moves a failed song back into line.
- `App\Livewire\Tracks\Index`, styles in `resources/css/tracks.css`; server toasts via `$this->dispatch('toast', message: …)`.
- *(actual: choosing a file and Upload file only toast; the queue resets on reload because there is no storage yet. "Computer only" is not enforced; the sheet says the church PC does the splitting.)*

## Step 9 — Practice player (07)
- [x] Layout: metronome beats (only while on), Key and Speed, lyrics card as tall as the stems panel, stem mixer, and the transport in a bar fixed to the bottom like a video player.
- [x] Seek line split by section and coloured by type (verse lime, chorus blue, bridge purple, intro/outro grey); the playhead drags to any second and keeps the loop; tapping a section jumps to its start and loops it.
- [x] Transport: loop, previous and next section, play, metronome. Metronome has 4 beat bars, BPM 72, follows speed (90% shows 65), turns on with play and locks to the song, stops on pause, can be turned on from the side button while paused and resets when play is pressed.
- [x] Mixer: mute and solo (muting greys a stem; soloing greys the others) and volume sliders with the value bubble.
- `resources/js/practice.js` is the mockup's practice code ported into `initPractice(cfg)`; `PracticeController`, `songs/practice.blade.php`, `resources/css/practice.css`. Data from `SampleData::practice()`.
- *(actual: playback is **simulated** (a timer moves the playhead and clicks the metronome); there is no audio until Phase 6. The previous/next section buttons were inert in the mockup and now work. Key stepper toasts instead of changing key.)*

## Step 10 — Practice lyrics view (07)
- [x] A separate copy that follows the recording's arrangement (Intro, V1, V2, Chorus, V3, Chorus, Bridge, Chorus, Outro), not the church's chart.
- [x] Not scrollable by hand (wheel blocked); the active line stays centred (verified to 0 px); light fade; tapping a line jumps there; empty sections show "Instrumental" or their chord line while that part plays.

## Step 11 — Practice lyric editor (07)
- [x] Mode tabs: **Chords & sections** and **Line timing**. Done saves both; edits survive switching.
- [x] Chords & sections reuses the Step 5 editor (`ChordEditor.makeEditor`), without section buttons: sections come from the recording.
- [x] Line timing: player strip (play, seek, time to a tenth), per-line time as plain text with − + (half a second) and Start now on the far right, tapping a line sets it to the current moment, the playing line is marked, chords hidden, editing locked, looping off.
- [x] Sections have no times of their own: each starts at its first line (an empty section keeps its own time), and saving redraws the seek line from the lyric timing.
- *(actual: edits are held in the page only; nothing is saved to a server yet. The three steps ship together because they share one script and one screen.)*

## Step 12 — Live (08, 09)
- [x] Operator: the bottom bar is the song's sections in sung order (V1 · PC · C · V2 · PC · C · B · C, each repeat its own button): current filled, next outlined, past dimmed. Tapping one moves the chart so that section's header sits at the top and glows. LIVE badge, "5 following", End.
- [x] Follower: LIVE badge, the "Following Ana · Now on Chorus" bar with Leave. After leaving, the badge turns grey, the screen stops jumping, "Ana is on Bridge" keeps updating, Key and Capo come back, and the button becomes Rejoin, which returns to wherever the band is now.
- [x] Two separate doors: `/live/operator` and `/live/follower` (`LiveController::operator` / `::follower`), so each can get its own policy later.
- `resources/js/live.js`, `resources/css/live.css`, `live/*.blade.php`, `SampleData::live()`.
- *(actual: no server yet, so the two pages talk through a `BroadcastChannel`: open both in two tabs of one browser and the follower really jumps. The real version syncs the **section id** over Laravel Reverb (Phase 5), never the scroll position. Verified in a two-tab Chrome run. The follower's song position ("song 2 of 4") is static text; setlist advance is not simulated.)*

## Step 13 — Auxiliary pages
- [x] **Settings** (`Settings\Index`): who you are (avatar, role), change PIN (toast), text size S/M/L and your own starting capo (real component state), a link to People, and **Sign out** (back to the sign-in screen).
- [x] **People** (`People\Index`, leaders only): the team with role badges, **Invite** sheet (name, role) that makes a one-time link you can copy, the "Invited" list with Copy link and cancel, tap a role to change it, the arrow resets a forgotten PIN. A name can't repeat (case-insensitive) and is required.
- Notifications are not needed (nothing in the plan uses them).
- *(actual: these two screens were not in the mockup, so they are designed from the rules in PLAN.md "Signing in" with the existing components. QR codes for invites are not drawn; the link is shown and copyable. "Leaders only" is a label for now: no policy until Phase 1. The invite link is made but not stored, so it does not open a real invite yet.)*

## Final step — Polish and mockup cross-check
- [x] Every mockup screen exists as a routed component; all 23 sample routes return 200 with no console errors or horizontal overflow at 390 wide.
- [x] Every control the mockup shows is reachable and has a handler or a "nothing saved" toast.
- [x] Empty states, link behaviour, back navigation (checked per step).
- [x] Compared each screen with the mockup at 390×844 during its own step.
- [x] Removed the `$stub` route closure, `scaffold/stub.blade.php` and the unused `welcome.blade.php`. The component gallery stays, routed outside production only.
- [x] Update the Development Plan's status line: scaffold complete, deviations listed.
- *(actual: app icons added (`public/img/icon-192.png`, `icon-512.png`, `apple-touch-icon.png`, an "AP" mark, since the wordmark is not square) and wired into the manifest and layout; this closes the Step 0 icons gap. Deviations to carry into Stage 3: the bottom tab bar is not in the mockup; playback is simulated; live sync uses `BroadcastChannel` as a stand-in for Reverb; setlist order and transitions live in the session; Settings and People are designed from PLAN.md.)*

---

## Log

| Step | Status | Notes / deviations |
|---|---|---|
| 0 | Done, staged for review | Dropped the Bunny font (system stack from the mockup) and the Vite font plugin. Checked at 390x844 in Chrome, no console errors. |
| 1 | Done, staged for review | Gallery page checked at 390x844 in Chrome: toast, sheet (Esc closes), PIN dots, slider fill and the segmented control all work, no console errors. |
| 2 | Done, committed | Tested with Livewire tests and a Chrome run at 390x844: wrong PIN, success redirect, invite mismatch and done. No console errors. |
| 3 | Done, committed | 31 tests; Chrome run: 19 rows, search to 3, A-Z sheet scrolls to W, row opens the chart route. |
| 4 | Done, committed | 42 tests; Chrome run: text size cycles, key up gives Ab, leader Joy gives Bb and closes the sheets, auto-scroll moves the page. Dock made more opaque so chart text does not show through. |
| 5 | Done, committed | 43 tests; Chrome run through the editor: 12 lines and 3 markers load, tap Am gives `G - Am`, drag D onto a letter shows the slice and lands, Chorus/Verse/Intro drag in, verses renumber to 4, double-tap removes, chord line `G C D`, Save toast. No console errors. |
| 6 | Done, committed | 48 tests; Chrome run: the handle drag moved a song, the order survived a reload, the switch and Past tab work, no console errors. |
| 7 | Done, committed | 70 tests (12 new feature tests, 10 unit); Chrome run: swipe left/right/edge, pill, sheet open and close, saved `D - Am - D - G`, reorder re-resolves to `D - Em - A - D`. No console errors. |
| 8 | Done, committed | 78 tests; Chrome run: validation messages, link error, add closes the sheet and shows the toast, Try again, `/tracks/new` auto-opens. No console errors. |
| 9–11 | Done, committed | 79 tests. One Chrome run covered: 9 sections, 30 lyric lines, centred to 0 px and wheel-proof, play brings the metronome in (72 BPM, 4 bars), 90% gives 65 BPM, section tap loops, playhead drag keeps the loop, line tap jumps, mute/solo, editor with 28 lines and 9 markers, timing with 30 rows, Start now set 0:40.0 and + gave 0:40.5, chords hidden in timing and back after. No console errors. |
| 12 | Done, committed | 82 tests; two-tab Chrome run: tap section 5 moved both pages, header at 96 px on each, leave kept the follower still while the operator went to Bridge, Rejoin returned to Bridge. No console errors. |
| 13 | Done, committed | 89 tests; Chrome run: settings from the Library profile button, text size, People, validation, invite link made and copied to the clipboard, pending list, role cycle, sign out. Fixed a Livewire morph bug (the link field reused the Name input; each sheet branch now has a `wire:key`). |
| Final | Done | Stubs removed, icons added, all routes swept clean, 89 tests passing. |
