<?php

namespace App\Services;

use App\Exceptions\InvalidBackup;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * The "with tracks" backup: a zip holding backup.json (the everyday backup plus a `tracks` list) and the audio
 * of every finished practice track. Audio is already compressed, so it is stored, not squeezed again.
 *
 * Reading never unpacks the zip onto the disk by the names inside it: each stem is copied from the entry the
 * file's own list names to a path this app chooses.
 */
class BackupArchive
{
    /** One stem, and all of them: a guard against a zip that says it is small and is not. */
    private const MAX_STEM = 500 * 1024 * 1024;

    private const MAX_TOTAL = 8 * 1024 * 1024 * 1024;

    private const MAX_ENTRIES = 20000;

    private const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(private Backup $backup) {}

    public static function available(): bool
    {
        return class_exists(ZipArchive::class);
    }

    /** Make the zip in the temporary folder and return where it is. The caller sends it and deletes it. */
    public function build(): string
    {
        $dir = Storage::disk(SongRequests::DISK)->path('tmp');
        is_dir($dir) || mkdir($dir, 0775, true);
        foreach (glob($dir.'/backup-*.zip') ?: [] as $old) {
            if (filemtime($old) < time() - 86400) {
                @unlink($old);   // left behind by a download that was cut off
            }
        }

        $data = $this->backup->export();
        $data['tracks'] = [];
        $path = $dir.'/backup-'.Str::random(16).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('Could not make the backup file.');
        }

        foreach ($this->backup->trackSets() as $i => $set) {
            $stems = [];
            foreach ($set['stems'] as $s) {
                $entry = 'tracks/'.($i + 1).'/'.$s['stem'];
                $zip->addFile($s['path'], $entry);
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                $stems[] = ['stem' => $s['stem'], 'mime' => $s['mime'], 'size' => $s['size'], 'file' => $entry];
            }
            $data['tracks'][] = $set['meta'] + ['stems' => $stems];
        }
        $zip->addFromString('backup.json', json_encode($data, self::JSON_FLAGS));

        if (! $zip->close()) {
            @unlink($path);

            throw new \RuntimeException('Could not finish the backup file (is the disk full?).');
        }

        return $path;
    }

    /**
     * Open a backup file of either kind and check it, writing nothing.
     *
     * @return array{0: array<string,mixed>, 1: ?ZipArchive} the data, and the open zip when the audio came with it
     */
    public function read(string $path): array
    {
        $head = (string) @file_get_contents($path, false, null, 0, 4);

        return $head === "PK\x03\x04" ? $this->readZip($path) : [$this->backup->parse((string) file_get_contents($path)), null];
    }

    private function readZip(string $path): array
    {
        if (! self::available()) {
            throw new InvalidBackup('This server cannot open zip files, so the backup with tracks cannot be restored here.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new InvalidBackup('That zip file cannot be opened. It may be damaged or only partly uploaded.');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new InvalidBackup('That zip has far too many files to be a backup.');
        }

        $json = $zip->statName('backup.json');
        if (! $json) {
            throw new InvalidBackup('That zip is not an Agape Psalms backup (there is no backup.json inside).');
        }
        if ($json['size'] > 25 * 1024 * 1024) {
            throw new InvalidBackup('The backup.json inside is too big to be right.');
        }
        $data = $this->backup->parse((string) $zip->getFromName('backup.json'));

        // every file the list promises must be in the zip, whole
        $total = 0;
        foreach ($data['tracks'] ?? [] as $t) {
            foreach ($t['stems'] as $s) {
                $e = $zip->statName($s['file']);
                if (! $e) {
                    throw new InvalidBackup("The zip is missing the {$s['stem']} track of \"{$t['title']}\".");
                }
                if ($e['size'] < 1 || $e['size'] > self::MAX_STEM || $e['size'] !== (int) $s['size']) {
                    throw new InvalidBackup("The {$s['stem']} track of \"{$t['title']}\" is not the size the backup says it is.");
                }
                $total += $e['size'];
            }
        }
        if ($total > self::MAX_TOTAL) {
            throw new InvalidBackup('The tracks in that zip add up to far more than is sensible.');
        }

        return [$data, $zip];
    }
}
