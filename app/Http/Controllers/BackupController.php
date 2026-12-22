<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Setlist;
use App\Models\Song;
use App\Services\Backup;
use App\Services\BackupArchive;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The backup file: every song and setlist in one download. Admins only (it names people). */
class BackupController extends Controller
{
    public function download(Backup $backup): StreamedResponse
    {
        Gate::authorize('manage-people');

        $data = $backup->export();
        Activity::record('backup.exported', null, ['songs' => count($data['songs']), 'setlists' => count($data['setlists'])]);

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)),
            $backup->filename(),
            ['Content-Type' => 'application/json; charset=UTF-8', 'Cache-Control' => 'no-store'],
        );
    }

    /** The same backup plus the audio of every finished practice track, as one zip. Can take a while and be large. */
    public function downloadWithTracks(Backup $backup, BackupArchive $archive): BinaryFileResponse
    {
        Gate::authorize('manage-people');
        abort_unless(BackupArchive::available(), 501, 'This server cannot make zip files.');

        set_time_limit(0);   // minutes of audio add up
        $path = $archive->build();
        Activity::record('backup.exported', null, ['songs' => Song::count(), 'setlists' => Setlist::count(), 'tracks' => true]);

        return response()->download($path, $backup->filename(withTracks: true), ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend(true);
    }
}
