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
- Chart editing: move chords, label verse, chorus and bridge
- Transpose and capo
- Setlists shared by the team
- Search, and grouping by title or artist
- Auto-scroll
- ChordPro import and export (`[C]First line [G]here`), so songs can move to and from other apps
- Search on Ultimate Guitar: a button that opens their search for the song title in a new tab, where versions and star ratings can be compared
- Paste to import: paste a copied chart (chords written above the lyrics) and it becomes an editable chart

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
- Count-in

### Per person

- Own login
- Own key, capo and notes on shared songs
- Leader keys: each song remembers the key every song leader uses, and when they last used it, so nobody has to recall it. Choosing a leader moves the whole chart to their key, and a setlist uses the key of whoever is leading that song. Saved from the song's ⋯ menu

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
2. **Songbook:** logins, songs, chart editor, transpose, setlists, ChordPro import, paste to import, Ultimate Guitar search button.
3. **Offline:** save a setlist on the device.
4. **Live mode:** operator section buttons, followers jumping, leave and rejoin.
5. **Practice:** upload, split on the PC, play on any device.
6. **Song requests:** the pending queue, then the YouTube helper only if wanted.
7. **Extras:** tempo, looping, personal keys and notes, leader keys.

The songbook comes first because it is useful on its own and needs no AI.

## Still to decide

- Framework (Laravel would let us reuse what we know from ICVault)
- Domain or subdomain
- Who may add, edit and delete songs
- Whether the split-screen lyrics are needed for services, or only for practice
- Where live mode's Reverb server runs: on the VM (needs internet in church, and a long-running process on a 1 GB machine) or on the church PC (local network only, but that PC must be on during services)
- Who may start live mode and become the operator
