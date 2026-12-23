# Agape Psalms

A songbook and practice app for a church music team. It installs on phones as a PWA.

- **Library:** chord charts, transposed per person (key and capo are remembered), with a leader's key per song.
- **Setlists:** a service's songs in order, with a song leader, per-song keys and transitions. A setlist can be kept on the phone for offline use.
- **Live mode:** one person operates and everyone else follows, in real time (Laravel Reverb).
- **Tracks and practice:** a song's stems (vocals, drums, bass and more) played back with mute and solo per stem, tempo and key changes, section looping, a count-in, and lyrics that follow the recording. Tracks are split in the browser of the church PC with HT-Demucs, so the server never does the heavy work.
- **Backups:** every song and setlist in one file, or a zip that also holds the practice audio.

A track and a song only reference each other. Deleting one never deletes the other. A song can have several tracks (other versions), and a track can be given to several charts.

## Stack

Laravel 13, PHP 8.4, Livewire 4, Alpine, Vite, Tailwind 4, MySQL, PHPUnit 12 (the tests run on SQLite in memory). Real-time uses Laravel Reverb.

## Setup

You need PHP 8.4 with Composer, a recent Node, and MySQL.

```bash
composer setup            # installs packages, copies .env, makes the key, migrates, builds the assets
```

Then set the database and the first Admin in `.env`:

```dotenv
DB_DATABASE=agape_psalms
DB_USERNAME=root
DB_PASSWORD=

ADMIN_NAME=Your Name
ADMIN_PIN=0000            # the Admin's sign-in PIN. Keep the real value in .env only
```

Create the database, then:

```bash
php artisan migrate
php artisan db:seed       # makes only the Admin from ADMIN_NAME and ADMIN_PIN
```

Everyone else is invited from the People screen (Settings, Admins only). People sign in with a PIN.

### Demo data

For a look around with a team, songs and setlists already in place:

```bash
php artisan db:seed --class=DemoSeeder
```

The demo team all use PIN `1234`. Do not run this on a live site.

## Running it

```bash
composer dev              # the web server, queue worker, logs and Vite together
php artisan reverb:start  # live mode (a separate process)
```

Live mode needs `REVERB_APP_ID`, `REVERB_APP_KEY` and `REVERB_APP_SECRET` in `.env`. Make up your own values. Without Reverb running, the rest of the app works and live mode falls back to refreshing.

## Roles

| Role | Can |
| --- | --- |
| Admin | Everything: run the splitter, manage people, give a chart its track references, back up and restore |
| Leader | Manage tracks and edit practice lyrics, plus everything an Editor can do |
| Editor | Edit songs and setlists, lead live mode |
| Member | Read, practise and follow live mode |

## Splitting songs

Splitting happens on the Tracks page, for Admins, on the church PC.

- The first split downloads the model (about 285 MB) into the browser's cache, and it is reused after that.
- A YouTube link is fetched on the server with **yt-dlp**, so the server needs `yt-dlp` and Node on its path (see `YTDLP_BINARY` and `YTDLP_JS_RUNTIME` in `.env`). An uploaded audio file needs neither.
- The page is served cross-origin isolated so the browser can use several processor cores. That only applies to people who can split.

## Backups

Settings has two downloads: songs and setlists in one file, and a zip that adds the practice audio. To restore from the command line:

```bash
php artisan backup:restore path/to/backup.zip            # adds what is missing, keeps what is already there
php artisan backup:restore path/to/backup.zip --replace  # the backup wins for what already exists
```

## Tests

```bash
composer test
```

## Going live

- Serve over **HTTPS**. The PWA, offline mode and the secure cookie all need it.
- In `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and a real `APP_URL`.
- Run `npm run build`, `php artisan migrate --force`, and `php artisan config:cache`.
- Keep `storage/` (stems and uploads live in `storage/app/private`) and the database in your backups.
- Host Reverb with TLS behind the same domain, and set `REVERB_HOST`, `REVERB_PORT` and `REVERB_SCHEME` to match.
- Check the CCLI licence covers the words and chords you put in the library.

## More

The plan, phase by phase, is in [docs/Development Plan.md](docs/Development%20Plan.md). The design reference is the mockup `Agape Psalms UI v2.html` in the project root.
