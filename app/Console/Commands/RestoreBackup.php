<?php

namespace App\Console\Commands;

use App\Exceptions\InvalidBackup;
use App\Services\Backup;
use App\Services\BackupArchive;
use Illuminate\Console\Command;

/** Restore a backup (either kind) from a file on the server. For a backup too big for the browser to upload. */
class RestoreBackup extends Command
{
    protected $signature = 'backup:restore {file : path to the .json or .zip backup} {--replace : let the backup win for songs, setlists and tracks that already exist}';

    protected $description = 'Restore songs, setlists and (from a zip) practice tracks from a backup file';

    public function handle(BackupArchive $archive, Backup $backup): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("No such file: {$file}");

            return self::FAILURE;
        }

        try {
            [$data, $zip] = $archive->read($file);
            $p = $backup->preview($data, hasAudio: $zip !== null);
            $this->line("{$p['songs']} songs ({$p['songs_new']} new), {$p['setlists']} setlists ({$p['setlists_new']} new), {$p['tracks']} practice tracks ({$p['tracks_new']} new)");
            if ($this->option('replace') && ! $this->confirm('Replace what matches? Edits made to those since the backup are lost.')) {
                return self::SUCCESS;
            }
            $done = $backup->restore($data, (bool) $this->option('replace'), null, $zip);
        } catch (InvalidBackup $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($done as $what => $n) {
            $this->line(str_pad(str_replace('_', ' ', $what), 20).$n);
        }

        return self::SUCCESS;
    }
}
