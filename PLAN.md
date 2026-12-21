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

## Form of the app

A PWA: a web app that can be installed on phones, tablets and computers.

- One codebase, no app store, one update reaches everyone
- Needs HTTPS, a manifest and a service worker
- Tonight's setlist can be saved on the device for use without signal
- Phones and tablets: read charts and play tracks
- Computer: also splits songs and runs live mode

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

## Permissions for songs

Many worship songs are copyrighted. Storing charts and lyrics or showing them in services usually needs a licence such as CCLI. Check whether the church already has one. Keep the app behind logins.

## What can be reused from ICVault's Stem Splitter

- Splitting in a background worker
- Player, mixer, pitch shifting, chord and lyric display, live mode
- Saving songs to the server in small pieces
- Phone layout

## Build order

1. **Prove the risky parts on phones:** install as a PWA, play six tracks in sync, keep playing with the screen locked (iPhones especially).
2. **Songbook:** logins, songs, chart editor, transpose, setlists, ChordPro import.
3. **Offline:** save a setlist on the device.
4. **Practice:** upload, split on the PC, play on any device.
5. **Song requests:** the pending queue, then the YouTube helper only if wanted.
6. **Extras:** tempo, looping, personal keys and notes.

The songbook comes first because it is useful on its own and needs no AI.

## Still to decide

- Framework (Laravel would let us reuse what we know from ICVault)
- Domain or subdomain
- Who may add, edit and delete songs
- Whether live mode and the split-screen lyrics are needed for services, or only for practice
