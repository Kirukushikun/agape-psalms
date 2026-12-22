# Agape Psalms: idea and plan

A songbook and practice app for a church music team. Companion in name to Agape LifeCast.

Status: idea stage, nothing built yet (written 21 December 2026).

## Why

- **Practice:** hearing the parts separately makes it much easier to learn them on keys. We used Moises for this before.
- **Songbook:** one shared place to collect, edit and arrange chord charts, like SongbookPro.

## Who it is for

A small group, for personal and church use. A separate app, not part of ICVault.

## Core idea

The song comes first. Separated audio is an optional extra.

A song can be added in seconds as a chart only. Tracks can be attached later.

## Features

### Songbook

- Title, artist, key, and lyrics with chords
- Chart editing, with two modes:
  - **Visual:** the chart as it looks. Tap chords in a palette to stack them on a word (shown as `G - Am - Bm`), or drag one onto an exact letter, where a glowing slice shows the gap between letters. Double-tap a chord to remove it. A check button saves without leaving the editor.
  - **Sections:** a row of buttons (Intro, Verse, Pre-chorus, Chorus, Bridge, Tag, Outro), each with its own colour. Drag one up into the chart; a horizontal slice shows the gap between lines where the section will start. Existing section markers drag between lines by a grip, but cannot jump past their neighbours. Double-tap a marker to remove it.
  - **Verses number themselves** by position: adding a verse between Verse 1 and Verse 2 makes it Verse 2 and the old Verse 2 becomes Verse 3.
  - **Chord lines for empty sections:** a section with no lyrics (an intro, solo or instrumental) shows an "Add chords" row. Tap it, then tap chords in the palette to line them up in order (`G  C  D`), or drag a chord onto the row, where a slice shows the gap between chords. Tap a chord to select it and stack another on it (`C - Em`); double-tap removes it, and the arrows move it along the row. Removing every chord brings back "Add chords". A section dropped where another starts goes above it, empty, so Intro can sit above Verse 1. Saved in ChordPro as `[G]   [C]   [D]`.
  - **ChordPro:** the same song as plain text with chords in brackets, for pasting, fast typing and exporting.
- Transpose and capo
- Setlists shared by the team
- Search, and grouping by title or artist
- Auto-scroll
- ChordPro import and export (`[C]First line [G]here`), so songs can move to and from other apps
- Search on Ultimate Guitar: a button that opens their search for the song title in a new tab, where versions and star ratings can be compared
- Paste to import: paste a copied chart (chords written above the lyrics) and it becomes an editable chart

### Setlists

- **Moving between songs:** a song opened from a setlist looks like the normal chart, with the same actions at the top. Swipe left for the next song and right for the previous one. A line under the top bar has one segment per song, with the current song's segment in green. A "Next · song" pill also moves on.
- **Transitions:** chords that lead from one song into the next. Off until someone adds one; until then a faint "Add transition" header sits under the last section. Once saved it shows as a normal section, `TRANSITION` with an edit pencil, then the chords (for example `D - D7 - G`) and "into Amazing Grace · Chorus".
  - **From:** this song's last chord by default; can be changed to another chord in the song's key.
  - **Into:** a section of the next song (verse, chorus, bridge), because bands don't always start on the first verse. Its first chord is the target.
  - **Chords:** suggestions worked out from the From and target chords: Direct, Dominant (V7), ii–V and Sus lift. Or type your own.
  - **What is saved:** the From chord, the section and the style, not the target chord. If the setlist is reordered or the next song's key changes, the suggested chords are worked out again from the new next song. If the new song lacks that section, it falls back to the first one and says so.
  - **Your own chords** stay as typed. If the next song or its key has changed since they were written, a note asks to check them.

### Live mode

For services: one person, the operator, moves the whole team through the song from their phone. The operator usually plays an instrument too, so moving takes a single tap.

- **Starting:** the operator taps Go live on a song or setlist. The team's phones join and show a LIVE badge.
- **Operator:** the bottom bar (normally Key, Capo and Practice) becomes the song's sections in the order they are sung, for example V1 · PC · C · V2 · PC · C · B · C. A repeated section gets its own button each time. Tapping one sends everyone there. The current section is filled, the next one outlined and past ones dimmed.
- **Everyone:** when the operator taps, every screen jumps so that section's header is at the top, and the header glows. Nothing else is dimmed or boxed. Between taps anyone can scroll freely.
- **Sync by section, not by scroll position:** screens differ in size, text size, key and capo, so the app sends which section is current and each phone scrolls its own layout to it.
- **Setlists:** when the operator moves to the next song, everyone moves with them.
- **Followers:** the bottom bar shows who they are following and where the band is, with a Leave button. While following they don't see Key and Capo. After leaving, their screen stops jumping, the LIVE badge turns grey, and their own Key and Capo come back with a Rejoin button that returns them to the current section.
- **Handing over:** the operator role can be passed to someone else, for example the sound desk.
- **How:** Laravel Reverb (WebSockets) with Echo on the phones. Reverb could run on the church PC so it works over the local network without internet; to decide (see below).

### Practice

- Six tracks: vocals, drums, bass, guitar, piano, other
- Mute, solo and volume per track
- Change key (audio and chords together)
- Slow down or speed up
- Loop a section
- **Layout:** metronome beats (when on), Key and Speed at the top, then the lyrics, then the stem mixer. The playback controls sit in a bar fixed to the bottom of the screen, like a video player: seek line, time, then loop, previous section, play, next section and metronome.
- **Practice lyrics:** a separate copy of the lyrics that follows the recording's exact arrangement, not the arrangement the church uses, so it is edited on its own and never changes the saved chart.
  - Shown as a card as tall as the stem mixer. It cannot be scrolled by hand: the current line stays in the middle and moves with playback, and the other lines stay readable. Tapping a line jumps there.
  - **Editing** has two modes, switched by tabs at the top. Done saves both; edits in one mode are kept when switching.
    - **Chords & sections:** the same chord editor as charts (chords on letters, chord lines for empty sections, section markers dragged between lines). The sections come from the recording, in its order, so there are no section buttons. Empty sections such as an intro can hold a chord line, which shows in the lyrics view while that part plays.
    - **Line timing:** a player at the top (play, seek, time to a tenth of a second). Every line, and every empty section, has its start time as plain text, with − and + (half a second each) and Start now on the far right. While the song plays, tapping a line or its Start now sets that line to the current moment. The line playing is marked. Chords are hidden here, and lyrics, chords and sections can't be changed, so a stray tap can't move them. Section looping is off while editing.
  - **Sections have no times of their own:** each starts where its first line starts (an empty section keeps its own time), and the seek line's sections follow the lyric timing.
- **Seek line split into sections:** no waveform. The seek line is cut into the song's sections (intro, verses, choruses, bridge, outro), each as wide as it is long and coloured by type (verse lime, chorus blue, bridge purple, intro and outro grey), with short labels underneath. Played parts are full colour, the rest faint.
  - Tapping a section loops it and jumps to its start.
  - The playhead circle can be dragged to any second. Dragging only moves the playhead and keeps the current loop, so practice can start a few seconds before the looped section.
  - The sections and their times come from the practice lyrics (the recording's arrangement), not the church's chart.
- **Metronome:** tempo (BPM) and time signature are detected when the song is imported and can be corrected.
  - A row of beat bars above Key and Speed, one per beat (four for 4/4), shows only while the metronome is on. The first beat of each bar is accented, in light and sound.
  - Pressing play turns the metronome on, locked to the song's beat. It follows the speed setting (90% of 72 BPM shows 65) and stays in time through loops.
  - Pausing stops it. While paused it can be turned on from the button beside the controls and ticks on its own; pressing play then resets it to follow the song.

### Per person

- Own login (see Signing in)
- Own key, capo and notes on shared songs
- Leader keys: each song remembers the key every song leader uses, and when they last used it, so nobody has to recall it. Choosing a leader moves the whole chart to their key, and a setlist uses the key of whoever is leading that song. Saved from the song's ⋯ menu

## Signing in

Quick and low-hassle. The data isn't sensitive; logins are there to know who is who (personal keys and notes, leader keys, names in live mode, who may edit) and to keep copyrighted charts private.

- **Invite only:** a leader adds team members by name and sends each an invite link or QR code. There is no public sign-up.
- **PIN, not password:** on first open the person picks a 4 to 6 digit PIN.
- **Stay signed in:** each phone stays signed in for months, so nobody logs in before a service or gets locked out during one.
- **New phone:** choose your name from the team list and enter your PIN.
- **Forgot the PIN:** a leader resets it. No email is needed.
- **Roles:** Admin (manages people), Editor (edits songs and setlists), Member (views, practises, follows live).
- **Basic care:** PINs are stored hashed, and wrong attempts are limited (for example five tries, then a short wait).
- **Not used:** passwords (forgotten, slow to type on a phone); email links (on iPhones an installed web app doesn't share sign-ins with Safari, so a link signs in the wrong place; if email is ever added, use a 6-digit code typed into the app); Google sign-in (unreliable inside installed iPhone web apps, and not everyone uses Google); one shared team code (nobody would have their own keys, notes or name in live mode).
- **How:** a small custom login in Laravel: the names list, a PIN check, then a long-lived "remember me" session.

## Form of the app

A PWA: a web app that can be installed on phones, tablets and computers.

- One codebase, no app store, one update reaches everyone
- Needs HTTPS, a manifest and a service worker
- Tonight's setlist can be saved on the device for use without signal
- Phones and tablets: read charts, play tracks, and lead or follow live mode
- Computer: also splits songs

## Splitting

Splitting runs on a strong computer (the owner's PC), in the browser, using HT-Demucs (6 sources, about 285 MB, downloaded once). The server never splits.

### Song requests

1. Anyone pastes a link or asks for a song. It is saved as **Pending**.
2. When the splitter is opened on a capable PC, it takes pending requests one at a time.
3. The PC gets the audio, splits it and uploads the tracks.
4. The song becomes **Ready** for everyone.

Rules:

- Statuses: Pending, Splitting, Ready, Failed (with the reason and a retry button)
- A request being split is claimed so two PCs don't do it twice, and released if abandoned
- A song already requested or split is shown instead of added again
- The chart can be written while the audio is still pending

### Getting the audio

- **File upload** is the dependable route.
- **YouTube link** is a convenience. YouTube often blocks cloud servers, so the audio should be fetched from the PC, which needs a small local helper (a web page alone can't do it). Blocks can be temporary or lasting.
- Downloading from YouTube is against its terms in most cases.

## Hosting

The same VM as ICVault (Google Cloud e2-micro, 1 GB RAM). It only serves pages and stores files.

- Own folder, database, database user and subdomain, with HTTPS
- A storage cap, leaving room for ICVault and the system
- Backups copied off the VM
- Swap space, and no heavy background services

### Limits to watch

- A split song is about 40 MB or more, so 20 GB holds at most about 500 songs, shared with everything else on the disk.
- Phone downloads use outgoing data. Google's Always Free tier includes only about 1 GB a month (about 25 song downloads), to be confirmed. Keep songs on the device after the first download and set a budget alert.
- Check whether the account is on the free trial (ends) or Always Free (continues, certain US regions only).
- Playing six tracks of a 4-minute song takes about 500 MB of memory on the phone. Test on the team's real devices.

## Charts from other sites

SongbookPro can import directly from Ultimate Guitar. We found no public API for it, so Agape Psalms does not fetch or scrape its results or charts: the person opens the site, copies the chart they want and pastes it in. This works with any chord site. Searching inside the app would need Ultimate Guitar's permission.

## Permissions for songs

Many worship songs are copyrighted. Storing charts and lyrics or showing them in services usually needs a licence such as CCLI. Check whether the church already has one. Keep the app behind logins.

## What can be reused from ICVault's Stem Splitter

- Splitting in a background worker
- Player, mixer, pitch shifting, chord and lyric display, live mode
- Saving songs to the server in small pieces
- Phone layout

## Build order

1. **Prove the risky parts on phones:** install as a PWA, play six tracks in sync, keep playing with the screen locked (iPhones especially).
2. **Songbook:** invite and PIN sign-in, roles, songs, chart editor, transpose, setlists, ChordPro import, paste to import, Ultimate Guitar search button.
3. **Offline:** save a setlist on the device.
4. **Live mode:** operator section buttons, followers jumping, leave and rejoin.
5. **Practice:** upload, split on the PC, play on any device.
6. **Song requests:** the pending queue, then the YouTube helper only if wanted.
7. **Extras:** tempo and metronome, looping, personal keys and notes, leader keys, setlist transitions.

The songbook comes first because it is useful on its own and needs no AI.

## Still to decide

- Framework (Laravel would let us reuse what we know from ICVault)
- Domain or subdomain
- Who gets the Admin and Editor roles
- Whether the split-screen lyrics are needed for services, or only for practice
- Where live mode's Reverb server runs: on the VM (needs internet in church, and a long-running process on a 1 GB machine) or on the church PC (local network only, but that PC must be on during services)
- Who may start live mode and become the operator
- Whether transition chords follow each person's own key and capo (probably yes, like the rest of the chart)
- Whether sections get a type (verse, chorus, bridge) so a transition into "Chorus" also finds a song's "Refrain"
- Whether live mode shows the transition, for example as a last section button before the next song
- How the tempo, time signature and section times are detected on import (from the split on the church PC, or entered by hand), and how easy they are to correct
- More practice-only lyric editing: copying a section from the chart, linked repeats (choruses sharing one set of lyrics), and writing chords in the recording's key
