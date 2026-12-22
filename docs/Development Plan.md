# Agape Psalms — Development Plan

**Stack baseline:** Laravel 13.17 (PHP ^8.3) · Livewire 4.4 · MySQL (Laragon locally; production DB to decide, see §1) · Vite · PHPUnit 12 · Laravel Reverb + Echo (live mode, added in Phase 6)
**References:** `docs/PLAN.md` (behavior spec) · `Agape Psalms UI v2.html` (UI contract, screens 00–09; the screen switcher and demo PIN are "mockup only") · `docs/ui-scaffold-checklist.md` (Stage 2 progress) · `docs/Development Playbook.md` (the method)

> **Status update:** the mockup (Stage 1) is done and approved. Stage 2, the UI scaffold, is **complete** (Steps 0–13 and Final; deviations are in `ui-scaffold-checklist.md`). §5 now starts from "swap hardcoded data for real data". Log deviations below as *(actual: …)* when they happen.

**Gaps in the spec to close before Phase 2** (the playbook's rule: if you can't write the table, you can't code it):

1. A state table for **setlist transitions** (§3.3).
2. A state table for **live sessions** (§3.3).
3. A state table for **invites** (§3.3).
4. The "Still to decide" list in `PLAN.md`, particularly: where Reverb runs, who may start live mode, and whether sections get a type.

---

## 1. Recommended tech per function

| Function | Default recommendation | Alternative / notes |
|---|---|---|
| Auth | Custom, invite-only: pick your name, enter a 4–6 digit PIN, `Auth::login($user, remember: true)` for a months-long session. PINs hashed (`Hash::make`). Throttled with `RateLimiter` (5 tries, then a short wait, keyed on user + IP). | No passwords, no email links (iOS PWAs don't share sign-ins with Safari), no Google sign-in. If email is ever added, use a 6-digit code typed into the app. |
| Roles & permissions | A `role` enum column on `users` (Admin, Leader, Editor, Member) plus Laravel **gates**. Admin: runs the splitter and manages people. Leader: also manages split tracks and edits practice lyrics. Editor: edits songs and setlists, leads live. Member: views, practises, follows. | A permissions package is overkill for four roles. |
| Core domain state machine | Two small services: `TransitionResolver` (from, section, style → chords) and `LiveSession` (operator, current section, followers). Plus status enums for invites and song requests. | Not one big machine like a case workflow; the state lives in these three places. |
| Real-time (live mode) | Laravel **Reverb** + Echo. Broadcast "current section" by section id, never scroll position. | Where Reverb runs is undecided: the VM (needs internet, a long-running process on 1 GB) or the church PC (local network only). Decide before Phase 6. |
| Notifications | None at first. | Maybe a web push when a split finishes; skip until asked. |
| File attachments | Stems and uploaded audio on the `local`/`public` disk, with a storage cap. Tracks are served with signed URLs or through a policy-checked route. | S3-compatible storage later if the VM disk fills (see Limits in `PLAN.md`). |
| Splitting | Done in the **browser** on the owner's PC (HT-Demucs); the server only stores the uploaded stems. Song requests are a Pending → Splitting → Ready/Failed queue. | A server-side worker is ruled out by the 1 GB VM. |
| Tempo / sections on import | Hand-entered at first, with detection as an extra. | *(To decide, see `PLAN.md`.)* |
| Backups + health check | Nightly DB dump plus the stems folder, copied off the VM. Laravel's `/up` health route. | `spatie/laravel-backup` if it behaves on the VM. |
| Import/export | ChordPro import and export (a parser class with tests), paste-to-import for chord-over-lyrics text. | The mockup's parser (`parse()`/`line()`) is the starting point. |
| Audit trail | A simple `activity` table for edits to songs, setlists and transitions: who changed what, when. Cheap now, painful to add later. | Skip per-line history. |
| Access log | Log sign-ins, failed PIN attempts and PIN resets, not every page view. | |
| Sensitive fields | Hash PINs (never needed back). Invite tokens stored hashed, single use, with an expiry. No other sensitive fields. | |
| Danger zone | Deleting a song, deleting a person, and removing stems (disk is limited): preview what will go, then type-to-confirm. | |
| Queue driver | `database` (already set). Stem processing, if any, and the tempo job are the only queued work. | Don't add Redis on a 1 GB VM. |
| Offline / PWA | Manifest, service worker, a setlist saved to the device (Cache API + IndexedDB). | Needs HTTPS. Phase 5. |
| Testing | PHPUnit feature tests per policy, per state table row and per service. Browser checks stay manual or Playwright on the phone-sized viewport, as for the mockup. | Pest is not installed; stay with PHPUnit. |
| Production DB | To decide: MySQL on the VM (shared with ICVault, own database and user) or SQLite for a team this small. | MySQL locally either way. |

---

## 2. Folder structure

```
app/
├── Enums/             # Role, InviteStatus, RequestStatus, SectionType, TransitionStyle
├── Models/            # see §3
├── Livewire/          # one folder per module = one screen (see §4)
│   ├── Auth/          #   SignIn, AcceptInvite
│   ├── Library/       #   Index
│   ├── Songs/         #   Show (chart), Editor, LeaderKeys
│   ├── Setlists/      #   Index, Show (setlist song + swipe), TransitionSheet
│   ├── Practice/      #   Tracks, NewSplit, Player, LyricEditor
│   └── Live/          #   Operator, Follower
├── Services/          # ChordPro parser, Transposer, TransitionResolver, LiveSession, PinLogin
├── Policies/          # one per model, the single source of truth
├── Jobs/              # tempo detection, cleanup
├── Events/            # LiveSectionChanged, LiveOperatorChanged (Reverb)
├── Observers/         # activity log
└── Listeners/

resources/views/…      # Blade + Livewire views, shared components in resources/views/components
routes/web.php         # thin: route → Livewire component, all behind `auth` except sign-in/invite
routes/channels.php    # live session channel authorization
```

**Conventions to commit to early**

- Authorization happens in **policies**, called from every entry point (list, chart, stems download, edit), never only from menu visibility.
- Role views stay separate components even when their bodies share partials: the live operator and follower screens are two components, so each gets its own lock.
- Chords are stored as **ChordPro text per line** (`[C]First line [G]here`), not as separate rows per chord. The editor converts to and from its in-memory shape (the mockup's `toEL`/`fromEL`).
- The action grammar from the mockup: double-tap removes (chords, section markers), a slice shows where a drop will land, a check button saves without leaving, **no disabled buttons**, a status or note explains inaction.
- Colours and tokens come from the mockup (`--bg #0A0A0C`, accent `#C9F36A`, and the section colours: verse lime, chorus `#7CC4FF`, bridge `#B49CFF`, intro and outro grey). Keep them as CSS variables.

---

## 3. Data model — migrations & relationships

### 3.1 Migration order (respects FK dependencies)

```
1. users                 (name, role, pin_hash, remember_token, active)           — exists; extend
2. invites               (user_id, token_hash, status, expires_at, accepted_at)
3. songs                 (title, artist, key, tempo_bpm, time_signature, created_by)
4. song_sections         (song_id, position, type, label, number?)                — church arrangement
5. song_lines            (song_section_id, position, chordpro text)               — one line per row; an
                          empty section holds one chord-only line like "[G]   [C]   [D]"
6. setlists              (name, service_date, created_by)
7. setlist_songs         (setlist_id, song_id, position, key_override, leader_user_id)
8. setlist_transitions   (setlist_song_id, from_chord, into_section, style, custom_chords?, written_for_song_id?)
9. user_song_settings    (user_id, song_id, key, capo, notes)                    — personal key/capo/notes
10. leader_keys          (song_id, user_id, key, last_used_at)
11. tracks               (song_id, stem name, file path, size, status)           — vocals, drums, bass, guitar, piano, other
12. song_requests        (song_id, source, status, claimed_by, claimed_at, reason)
13. practice_sections    (song_id, position, type, label)                         — the recording's arrangement
14. practice_lines       (practice_section_id, position, chordpro text, start_seconds)
15. live_sessions        (setlist_id?, song_id, operator_user_id, current_section, started_at, ended_at)
16. activity             (user_id, subject, action, payload, created_at)
```

### 3.2 Relationship map

```
User  1─* Invite
Song  1─* SongSection  1─* SongLine
Song  1─* PracticeSection 1─* PracticeLine         (separate copy, own arrangement and timing)
Song  1─* Track · Song 1─1 SongRequest · Song 1─* LeaderKey
Setlist 1─* SetlistSong *─1 Song
SetlistSong 1─0..1 SetlistTransition
User  *─* Song via UserSongSetting (personal key, capo, notes)
LiveSession *─1 Setlist? · *─1 Song · *─1 User (operator)
```

### 3.3 Modeling decisions worth locking in

- **Practice lyrics are a separate copy from the chart.** Editing them never changes the church chart. They carry their own sections and line times.
- **Sections have no start time of their own.** A practice section starts at its first line's `start_seconds`; the seek line is derived from that. An empty section (intro, solo) keeps its own time on its chord line.
- **Verse numbers are computed from position, not stored** (insert a verse and the later ones renumber). Store the type; derive the label.
- **Transitions store the recipe, not the result:** From chord, the *section name* in the next song, and the style. The chords are worked out each time from whichever song is now next. If that song lacks the section, fall back to its first section and show a warning. Custom chords stay as typed, with a "written for X" note kept in `written_for_song_id` so a change can be flagged.
- **Live mode syncs by section id**, never scroll position. Each phone scrolls its own layout to the section header.
- **Key and capo are per person**, applied at display time; the stored chart stays in the song's key.
- **Guards that must live in policy *and* query, not UI alone:**
  - Members can't edit songs or setlists; Editors can't manage people.
  - Only the current operator can change the live section or hand over the role.
  - Invite tokens are single use and expire.
  - A song request is claimed by one PC at a time and released if abandoned.
  - A song's tracks are never reachable by direct URL unless the song is visible to that user.

### State tables to write before Phase 2 (and turn into tests)

**Invite:** Pending → Accepted (PIN set) · Pending → Expired · Pending → Revoked (admin) · Accepted → *(PIN reset by a leader sends it back to Pending)*.

**Song request:** Pending → Splitting (claimed) → Ready · Splitting → Failed (reason, retry) → Pending · Splitting → Pending (claim released after timeout).

**Live session:** Idle → Live (operator starts) → Live (section changes, song changes) → Ended; a follower is Following ↔ Left, and Rejoin returns to the *current* section; the operator role can be handed to another person.

**Transition:** None → Saved (suggested style) · Saved → Saved (edited) · Saved → Resolved *again* (setlist reorder) → Warning (section missing; custom chords written for a different song).

---

## 4. UI module ↔ mockup mapping

| Mockup screen (static) | Real route | Component |
|---|---|---|
| 00 Sign in | `/sign-in` | `Auth\SignIn` (names grid, then PIN pad) |
| 00b Invite | `/invite/{token}` | `Auth\AcceptInvite` (make and confirm a PIN) |
| 01 Library | `/` | `Library\Index` |
| 02 Song chart | `/songs/{song}` | `Songs\Show` |
| 02b Leader keys | sheet inside `Songs\Show` | `Songs\LeaderKeys` |
| 03 Chart editor | `/songs/{song}/edit` | `Songs\Editor` |
| 04 Setlists | `/setlists` | `Setlists\Index` |
| 04b Setlist song | `/setlists/{setlist}/{position}` | `Setlists\Show` + `Setlists\TransitionSheet` |
| 05 Tracks | `/tracks` | `Practice\Tracks` |
| 06 New split | `/tracks/new` | `Practice\NewSplit` (computer only) |
| 07 Practice | `/songs/{song}/practice` | `Practice\Player` + `Practice\LyricEditor` |
| 08 Live · operator | `/live/{session}` (operator) | `Live\Operator` |
| 09 Live · band member | `/live/{session}` (follower) | `Live\Follower` |
| Screen switcher, demo PIN `1234` | — | *(mockup only; never ported)* |

---

## 5. Build order

Each phase ends runnable and demoable. Don't start a phase before the previous one's tests pass. After the scaffold exists, "build X" means: migrations, models and policies, then swap the component's hardcoded data for queries and its toast stubs for real actions, keeping the markup and the mockup's sample songs as seeders.

### Phase 0 — Prove the risky parts on phones
- Install as a PWA; play six tracks in sync; keep playing with the screen locked (iPhones especially); check memory on a real device. This is a throwaway spike. Do it before building on the assumption.

### Phase 1 — Foundation
- Layout, tokens, `auth` middleware, roles and policies, access log.
- Invite and PIN sign-in with throttling, then "stay signed in". Tests for: wrong PIN, lockout, expired invite, remember-me, reset by a leader.
- **Status: done (branch `build/phase-1`).** *(actual: Phase 0, the real-phone spike, is skipped: it needs physical devices and is still open. Migrations: `users` extended (name, role, instrument, avatar colours, `pin_hash`, `active`; email and password now nullable), `invites` (with `is_reset`), `activity` (the access log). `Role` and `InviteStatus` enums; services `PinSignIn` (5 wrong tries lock 30 s, 15 per hour lock the hour, per person) and `Invites` (single use, 7 days, only the token hash stored); gates `edit-songs` and `manage-people`; all screens except sign-in and invite sit behind `auth`; `/people` behind `can:manage-people`, and each People action re-checks. People and Settings now run on real data; `DatabaseSeeder` seeds the mockup team with PIN 1234 (refuses in production). Everything else is still scaffold sample data. Not done: deactivating a person, kicking out a signed-in person who becomes inactive, per-song policies (no songs table yet), and a PIN change screen.)*

### Phase 2 — Songbook core
- Songs, sections and lines; the ChordPro parser with tests (round trip); transpose and capo.
- Library (A–Z, search, group by title or artist), chart view, the chart editor (chords on letters, section buttons, auto-numbering, chord lines for empty sections).
- ChordPro import and export, paste-to-import, the Ultimate Guitar search button.
- **Status: done (branch `build/phase-2`).** *(actual: tables `songs` (with a chord-free `lyrics` column for search), `song_sections`, `song_lines`, `user_song_settings`, `leader_keys`; `SectionType` enum; services `ChordPro` (parse and render, `{start_of_*}` and `{comment:}` directives, `[Verse 1]` headings, chords-over-lyrics folded into the words) and `SongBook` (chart read and write, create, export, editor flat-lines to sections and back). Library, chart view, editor and a new "Add a song" page (`/songs/new`: type a title, paste a chart or load a file, Ultimate Guitar opens in a new tab) run on the database; key and capo are remembered per person; "Save my key" adds you to the leader keys; ChordPro export is a download. Editing, adding and deleting need Editor or Admin and are re-checked on the server. Still scaffold: the setlist, practice, live and tracks screens read `SampleData`; the editor's "ChordPro" text tab is not built (it was not in the mockup); no undo for a deleted song; no import of several songs at once. The seeded songs other than the four with their own sample chart share Amazing Grace's words, so a lyric search matches many songs until real charts are entered.)*

### Phase 3 — Setlists and transitions
- Setlists and ordering, swipe between songs, per-song key by leader, leader keys.
- `TransitionResolver` with its transition table and tests *before* the UI: Direct, Dominant, ii–V, Sus lift, custom, section fallback, reorder re-resolution.
- **Status: done (branch `build/phase-3`).** *(actual: tables `setlists`, `setlist_songs` (position, `key_override`, `leader_user_id`; position is not unique so a reorder can move several rows), `setlist_transitions` (one per song it leaves; recipe only). `TransitionResolver` was already built and tested in the scaffold and is unchanged. New service `Setlists` (add without duplicates, remove and close the gap, move, key, leader, transition save and recipe, and the songs "as played": chords moved to the setlist's key). Setlists screen: upcoming and past by date, tap a service to open it, drag to reorder, add from the library, new, edit and delete. Setlist song screen: swipe, key steppers (editors; a member gets a note), personal capo, "who is leading" (picking a leader sets the setlist's key to theirs and marks their key as used), remove from setlist, transitions. Library "Next up" and the chart's "Add to setlist" use the real data. Gate `edit-setlists` (Admin and Editor) is checked on every action. **Decision:** a transition belongs to the song it leaves, not to the gap by position as in the scaffold, so it follows that song when reordered and is worked out again against whichever song is now next; if that song becomes last the recipe waits, unsaved changes aside. Section names are now derived labels, so the sample "Refrain" is "Chorus". Not done: "Keep on this phone" is still only a switch (Phase 4); the length is estimated at 5.5 minutes a song because songs have no duration yet; no duplicate-a-setlist; the same song cannot appear twice in one setlist.)*

### Phase 4 — Offline
- Manifest, service worker, "save tonight's setlist on this device". Test on an installed iPhone PWA.
- **Status: built and verified in desktop Chrome (branch `build/phase-4`); still to be tried on a real installed iPhone.** *(actual: `public/sw.js` keeps the app's own files (build assets, icons, Livewire's script) and serves a saved page when the network is down, or slower than 3 s when a saved copy exists; it only handles GET and never stores a page by itself. `resources/js/offline.js` implements "Keep on this phone" (the switch on the Setlists screen): it asks `GET /setlists/{id}/offline.json` for the page list and a version, then fetches those pages with the person's own session into the `ap-pages-v1` cache. Saved per setlist: its overview, each song's setlist page, each song's chart, and the library. The version covers the order, keys, leaders, transitions and chart edits (a chart save now touches the song), so when online and idle the phone refreshes a changed setlist, and any copy older than 12 hours; a deleted setlist is forgotten. Offline: the swipe opens the next saved page directly, buttons that need the server (key, capo, reorder) say "You're offline" instead of failing, an "Offline · saved setlists only" pill shows, and any page that was not saved shows `/offline.html` with a list of what is saved. **Privacy:** signing out, or opening the sign-in page, deletes everything kept, so a shared phone does not hold the last person's pages. Limits: key and capo changes need a connection; the saved copy has the key and capo as they were when saved or last refreshed; iOS may clear a site's storage after about 7 days without use unless it is installed to the Home Screen, so install it and open the app before the week; Practice and Live need a connection. Verified: service worker control, saving, pages and styles offline, swipe offline, blocked buttons, unsaved fallback, refresh after a server change, and the sign-out clear.)*

### Phase 5 — Live mode
- Reverb, channel authorization, the operator bar, followers jumping by section, leave and rejoin, setlist moves, handing over. Tests for who may broadcast.
- **Status: done (branch `build/phase-5`), verified with two real browsers over Reverb.** *(actual: `laravel/reverb` and `laravel-echo` + `pusher-js`; one presence channel, `live` (`App\Broadcasting\LiveChannel`: anyone active may join, and the members list gives "N here"). Table `live_sessions` and `songs.arrangement`. Service `Live` holds the state table: one session live at a time; start (a second person is just taken to it; the operator starting another song switches it), end (the operator, or an Admin when the operator's phone has gone), section, song (setlist), hand over. Every call is checked against the session's CURRENT operator, so a handed-over phone cannot go on moving the band. Events (`LiveStarted/Ended/SectionChanged/SongChanged/OperatorChanged`) are sent only by the server, broadcast at once (no queue worker needed), and carry the section index, never a scroll position; the channel has no client events, so phones cannot talk to each other. Screens: operator (section buttons in the sung order, repeats get their own button, prev/next song for setlists, End and Hand over), follower (band's key, no capo; Leave brings back your own key and capo; Rejoin returns to where the band is now), `/live` sends each person to their door, a LIVE pill on every other page opens it, and a phone that slept or lost signal catches up from `/live/state` (on wake, reconnect, and every 20 s). New "Sung order" sheet on the chart menu sets the order a song is sung in. **Decisions:** Editors and Admins may start live mode (gate `lead-live`), anyone active can follow, and the operator can hand the role to anyone. "N here" counts phones on the live screens, not who has pressed Leave. Not done: where Reverb runs in production (the open question stands: the church PC works with no internet but must be on; on the VM it needs a long-running process and internet at church); TLS for Reverb in production; the transition is not shown in live mode; practice-section linking. To run locally: `php artisan reverb:start` next to the app, with `BROADCAST_CONNECTION=reverb` and the `REVERB_*` / `VITE_REVERB_*` values in `.env` (see `.env.example`), then `npm run build`.)*

### Phase 6 — Practice
- Upload and track storage, browser split on the PC, the song request queue, the player (mixer, key, speed, loop, seek line by section, metronome), the practice lyrics and both editor modes.

**Status: done, with the limits below.**
- *(actual)* **Queue and storage (6a):** `song_requests` (one per song, Pending → Splitting → Ready/Failed, a quiet claim goes back in line after 5 minutes) and `tracks` (six stems per song) on the private `local` disk. Stems are served by a policy-checked route with Range support (`/songs/{song}/tracks/{stem}`), never a public URL. Anyone may ask for a song; Leaders and Admins retry and re-upload anyone's request (gate `manage-tracks`), and edit practice lyrics.
- *(actual)* **The splitter (6d), ported from ICVault's Stem Splitter.** Runs on the Tracks page for Admins (gate `split-songs`, on a capable PC, the page is served cross-origin isolated for multi-core; there is no separate splitter page): an Admin's New split starts at once on this computer (`POST /tracks/splitter/claim` with the request's id), "Split now" on the first song in line starts that one (one song at a time; the rest wait), and each song shows the three stages (get the audio, split, compress and save). It claims a request, gets its audio (the uploaded file, or a YouTube link fetched by yt-dlp on the server, `POST /tracks/splitter/{id}/youtube`), splits it with HT-Demucs (ONNX, onnxruntime-web in a worker, always on the processor, never the graphics card), compresses each stem to **Ogg Opus** (160 kbps, about 1.2 MB a minute) and sends the six stems one by one (`PUT …/stems/{stem}`), sending a heartbeat every 15 s; a quiet claim returns to the queue after 5 minutes. The same protocol is open to any other splitter. Differences from ICVault: songs are shared through the request queue, not one person's library; no chord, beat or lyric detection; the browser-side library is gone.
- *(actual, verified)* In Chrome on this PC, WebGPU (12 cores, isolated): a 16 s clip claimed, fetched, split (3 parts, about 70 s each with first-run shader compile), compressed, uploaded and completed in 226 s; the six stems played in the practice player with the right length and sensible separation. The player decodes with the browser's decoder and falls back to WebCodecs (Ogg parsed by `ogg-opus.js`); both paths gave identical audio in Chrome.
- *(actual, verified)* The processor (WASM) engine, now the only one: in Chrome on this PC the same kind of 16 s clip (3 parts) was split, compressed and completed in about 30 s with 12 threads, from the dev server. The worker script lives in `public/js/splitter.worker.js` as a plain file, because the Vite dev server rewrites bundled files with imports a Blob worker cannot resolve (the worker then failed to start with "The splitting worker stopped unexpectedly").
- **Not verified:** full-length songs and their memory (ICVault estimates about 1.3 GB in the page for 10 minutes); anything on an iPhone (Ogg Opus decode in Safari, tab memory); the yt-dlp route against live YouTube (tested with a faked process only; YouTube may block the server at any time, so file upload stays the dependable route); the model and runtime load from huggingface.co and jsdelivr at run time (pinned, not self-hosted; check the model's licence). HTTPS is needed on the church PC for multi-core. The splitter is fixed to the processor (WASM) by choice, so expect it to be much slower than the 226 s WebGPU run above.
- *(actual)* **Practice lyrics** are one JSON column, `songs.practice` ({marks, lines with start seconds}), not two tables. Until someone edits them they are a copy of the chart spread evenly over the recording. Saving needs `edit-songs`.
- *(actual)* **The player (6c):** Web Audio, one source and gain per stem into one SoundTouch worklet (`@soundtouchjs/audio-worklet`): speed 50–150 %, key ±6 semitones, mute/solo/volume/reset, section loop (gapless, on the sources), seek line by section, previous/next, metronome on the audio clock (BPM and time signature from the song; the grid assumes beat 1 is at 0:00 of the recording). Checked in desktop Chrome with synthetic stems: load, play, speed (110 % advanced 2.18 s in 2 s), key (G +3 = Bb), loop wrap, mixer gains, metronome, editor save and reload.
- **Not done / not verified (player):** memory on a real phone (six decoded 4-minute stems are about 500 MB; the stems decode one by one to lower the peak, but this needs the Phase 0 phone test); playback with the screen locked; stems offline (Phase 4 caches pages, not audio); real-time-stretch quality on real music; progress and "you can close the app" depend on whatever runs the splitter sending heartbeats.

### Phase 7 — Extras
- Tempo detection, the YouTube helper (only if wanted), personal notes, anything left in "Still to decide".

### Phase 8 — Maintenance
- Backups copied off the VM, storage cap and cleanup, the danger-zone flows (preview → confirm → execute).

### Phase 9 — Hardening *(checklist-driven)*
- [x] Every route and action authorized by policy, not menu visibility. *(`RoleMatrixTest` runs every route and every Livewire action once per role and as a guest; a test also fails if any GET route other than the home page, sign-in and invites is reachable without `auth`.)*
- [x] No chart, track URL or setlist reachable by direct link that the list would hide. *(A deleted song's old links all 404; a stem is served only once all six exist, so a half-split song is not reachable; every signed-in person sees every song and setlist by design, the team being one group.)*
- [x] Every state-table transition has a reachable control and a real handler. *(Invite: PIN set, expiry, Cancel, Reset PIN. Request: ask, claim, complete, fail, Try again, release, timeout. Live: start, section, song, hand over, end, leave, rejoin. Transition: add, edit, remove, re-resolve, warning. Each has a test in `AuthScreensTest`, `SettingsPeopleTest`, `TracksTest`, `LiveModeTest`, `SetlistSongTest` or `TransitionResolverTest`.)*
- [x] Only the operator can change the live section; test with a follower's token. *(`HardeningTest`: a follower's Livewire calls and every service call are refused, the session is unchanged, and `/live/operator` sends a follower back.)*
- [x] PINs hashed, attempts throttled, invites single use and expiring. *(Existing tests, plus `HardeningTest`: hashes only, 4 to 6 digits only, nothing sensitive in the sign-in page.)*
- [x] Test coverage: happy path, every branch of the state tables, every role × action combination.
- [ ] Copyright: the app sits behind logins; check the church's CCLI licence. **Left for the church:** nothing in the code can settle whether the licence covers projecting or sharing lyrics and chords in an app, or storing split recordings. Practice tracks are the riskiest part: they are copies of recordings, so only upload what the church may copy.
- *(actual, added)* Deactivated people are signed out on their next request (`EnsureActive`, also re-run on every Livewire action). Every response carries `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy` (and HSTS over HTTPS). File uploads need a signed-in person and are throttled. `composer audit` and `npm audit` are clean. `.env.example` lists the production settings (`APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`).
- **Still to do before real use (needs the live site):** HTTPS; `APP_ENV=production`, `APP_DEBUG=false`; change the seeded PINs (the seeder refuses in production, but the local data has 1234); a test with two real phones.

---

## 6. Suggested first week

1. Finish `docs/ui-scaffold-checklist.md` Step 0 (shell, theme, routes stubbed). One checklist step per session.
2. Write the three state tables above on paper.
3. Phase 0's PWA and six-track spike on a real iPhone and a real Android phone.
4. Then Phase 1: invite and PIN sign-in, tested.

---

## Seeding

`php artisan db:seed` makes a clean slate: **one Admin and nothing else** (no songs, no setlists, no team). The name and PIN come from `ADMIN_NAME` and `ADMIN_PIN` in `.env` (never committed). Everyone else is invited from the People screen. The mockup's team, songs and setlists are `DemoSeeder` (`php artisan db:seed --class=DemoSeeder`, PIN 1234), used by the tests and for local look-and-feel work only.
