<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Fetches a YouTube video's audio with yt-dlp, for a splitting PC (browsers may not read YouTube's files).
 * Only the audio-only stream comes through, as M4A where possible, and the caller deletes it after sending.
 * YouTube may block the server at any time; file upload stays the dependable route.
 */
class YouTubeAudio
{
    public const MAX_MINUTES = 10;

    /** The 11-character id from any usual form of YouTube link, or null. */
    public static function videoId(string $url): ?string
    {
        if (! preg_match('~^(?:https?://)?(?:(?:www|m|music)\.)?(youtube\.com|youtu\.be)(/[^\s]*)?$~i', trim($url), $m)) {
            return null;
        }
        $path = $m[2] ?? '';
        $pattern = strtolower($m[1]) === 'youtu.be'
            ? '~^/([A-Za-z0-9_-]{11})(?:[/?#&]|$)~'
            : '~^(?:/watch\?(?:[^#]*&)?v=|/(?:shorts|embed|live|v)/)([A-Za-z0-9_-]{11})(?:[/?#&]|$)~';

        return preg_match($pattern, $path, $id) ? $id[1] : null;
    }

    /**
     * @return array{path: string, dir: string, title: string, artist: string}
     *
     * @throws \RuntimeException with a sentence fit to show the person
     */
    public function fetch(string $url): array
    {
        $id = self::videoId($url) ?? throw new \RuntimeException('That isn\'t a YouTube link.');
        $root = storage_path('app/private/youtube');
        $dir = $root.DIRECTORY_SEPARATOR.Str::random(20);
        File::ensureDirectoryExists($dir);

        // Under a web server the child gets a trimmed environment: give yt-dlp a temp folder, PATH (for node)
        // and, on Windows, SYSTEMROOT (without it networking won't start).
        $env = array_filter(['TEMP' => $root, 'TMP' => $root, 'TMPDIR' => $root, 'PATH' => getenv('PATH') ?: null, 'SYSTEMROOT' => getenv('SYSTEMROOT') ?: null]);

        try {
            $result = Process::timeout(240)->env($env)->run([
                config('services.ytdlp.binary'), '--no-playlist', '--no-cache-dir',
                '--js-runtimes', config('services.ytdlp.js_runtime'),
                '-f', 'bestaudio[ext=m4a][audio_channels<=2]/bestaudio[audio_channels<=2]/bestaudio[ext=m4a]/bestaudio',
                '--max-filesize', '80M',
                '--match-filter', 'duration <= '.(self::MAX_MINUTES * 60),
                '-o', $dir.DIRECTORY_SEPARATOR.'audio.%(ext)s',
                '--print', 'after_move:filepath', '--print', 'after_move:title', '--print', 'after_move:uploader',
                'https://www.youtube.com/watch?v='.$id,
            ]);
        } catch (ProcessTimedOutException) {
            File::deleteDirectory($dir);
            throw new \RuntimeException('Fetching took too long. Try again, or upload the file.');
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);
            report($e);
            throw new \RuntimeException('yt-dlp isn\'t installed on the server, or couldn\'t start.');
        }

        [$path, $title, $uploader] = array_pad(explode("\n", trim($result->output()), 3), 3, '');
        $path = realpath(trim($path)) ?: '';
        if (! $result->successful() || $path === '' || ! str_starts_with($path, realpath($dir).DIRECTORY_SEPARATOR) || ! is_file($path)) {
            File::deleteDirectory($dir);
            $missing = $result->exitCode() === 127 || str_contains($result->errorOutput(), 'is not recognized as an internal');
            throw new \RuntimeException($missing ? 'yt-dlp isn\'t installed on the server, or couldn\'t start.' : self::explain($result->errorOutput().$result->output()));
        }

        return ['path' => $path, 'dir' => $dir, 'title' => trim($title) ?: $id, 'artist' => trim($uploader) === 'NA' ? '' : trim($uploader)];
    }

    private static function explain(string $log): string
    {
        return match (true) {
            str_contains($log, 'confirm you') || str_contains($log, 'bot') => 'YouTube is refusing downloads from this server right now. Upload the file instead.',
            str_contains($log, 'does not pass filter') => 'Videos longer than '.self::MAX_MINUTES.' minutes aren\'t supported.',
            str_contains($log, 'max-filesize') || str_contains($log, 'larger than max') => 'This video\'s audio is too large.',
            str_contains($log, 'Private video') || str_contains($log, 'unavailable') || str_contains($log, 'removed') => 'This video isn\'t available.',
            str_contains($log, 'age') && str_contains($log, 'restricted') => 'Age-restricted videos can\'t be fetched.',
            default => 'Couldn\'t get the audio: '.Str::limit(trim(Str::afterLast(trim($log), 'ERROR:')) ?: 'unknown error', 200),
        };
    }
}
