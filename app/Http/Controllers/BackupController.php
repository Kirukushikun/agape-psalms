<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Services\Backup;
use Illuminate\Support\Facades\Gate;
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
}
