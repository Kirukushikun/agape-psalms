<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Enums\Stem;
use App\Exceptions\InvalidBackup;
use App\Livewire\Settings\Index;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use App\Services\Backup;
use App\Services\BackupArchive;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** The "with tracks" backup: a zip of the everyday file plus the audio of every finished practice track. */
class BackupTracksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-22');
        $this->seed(DemoSeeder::class);
        $this->signIn();
    }

    /** A finished set: six stems with distinct audio, practice timing and detected chords. */
    private function ready(string $title, ?Song $song = null, string $fill = 'a'): SongRequest
    {
        $r = SongRequest::create([
            'title' => $title, 'artist' => 'Some Band', 'source' => 'link', 'link' => 'https://example.test/x',
            'status' => RequestStatus::Ready, 'progress' => 100, 'detected_key' => 'G', 'tempo_bpm' => 92, 'beat_offset' => 0.25,
            'chords' => [['s' => 0, 'e' => 2.5, 'c' => 'G'], ['s' => 2.5, 'e' => 5, 'c' => 'D']],
            'practice' => ['lines' => [['text' => '[G]Hello there', 't' => 1.5]], 'marks' => [['type' => 'verse', 'at' => 0, 't' => null]]],
        ]);
        if ($song) {
            $r->songs()->attach($song->id);
        }
        foreach (Stem::cases() as $s) {
            $bytes = str_repeat($fill.substr($s->value, 0, 1), 400).random_bytes(64);
            Storage::disk('local')->put("tracks/r{$r->id}/{$s->value}", $bytes);
            Track::create(['song_request_id' => $r->id, 'stem' => $s, 'path' => "tracks/r{$r->id}/{$s->value}", 'size' => strlen($bytes), 'mime' => 'audio/ogg']);
        }

        return $r;
    }

    private function bytes(SongRequest $r, string $stem): string
    {
        return Storage::disk('local')->get($r->tracks()->where('stem', $stem)->first()->path);
    }

    private function zip(): string
    {
        return app(BackupArchive::class)->build();
    }

    /** Read a backup file, restore it, and let go of the zip (Windows will not delete an open file). */
    private function restoreFrom(string $path, bool $replace = false, ?callable $edit = null): array
    {
        [$data, $zip] = app(BackupArchive::class)->read($path);
        try {
            if ($edit) {
                $data = $edit($data);
            }

            return app(Backup::class)->restore($data, $replace, zip: $zip);
        } finally {
            $zip?->close();
        }
    }

    private function gone(SongRequest $r): array
    {
        $files = collect(Stem::cases())->mapWithKeys(fn ($s) => [$s->value => $this->bytes($r, $s->value)])->all();
        Storage::disk('local')->deleteDirectory("tracks/r{$r->id}");
        $r->delete();   // its tracks go with it

        return $files;
    }

    // ---- making the zip ------------------------------------------------------------------------------------------

    public function test_the_zip_holds_the_everyday_file_and_every_stem_stored_as_is(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();

        $z = new ZipArchive;
        $z->open($path);
        $data = json_decode($z->getFromName('backup.json'), true);

        $this->assertSame(Song::count(), count($data['songs']));
        $this->assertSame(Setlist::count(), count($data['setlists']));
        $this->assertCount(1, $data['tracks']);
        $set = $data['tracks'][0];
        $this->assertSame('Turn it up', $set['title']);
        $this->assertSame(92, $set['tempo_bpm']);
        $this->assertSame('[G]Hello there', $set['practice']['lines'][0]['text']);
        $this->assertCount(6, $set['stems']);
        foreach ($set['stems'] as $s) {
            $this->assertSame($this->bytes($r, $s['stem']), $z->getFromName($s['file']), "{$s['stem']} audio is byte for byte the same");
            $this->assertSame(ZipArchive::CM_STORE, $z->statName($s['file'])['comp_method']);   // audio is not squeezed again
            $this->assertStringNotContainsString('tracks/r', $s['file']);                        // no server paths in the file
        }
        $z->close();
        unlink($path);
    }

    public function test_only_finished_complete_sets_are_included(): void
    {
        $this->ready('Complete');
        $half = $this->ready('Five stems only');
        $half->tracks()->where('stem', 'piano')->delete();
        $this->ready('Still splitting')->update(['status' => RequestStatus::Splitting]);
        $lost = $this->ready('File went missing');
        Storage::disk('local')->delete($lost->tracks()->first()->path);

        $z = new ZipArchive;
        $z->open($path = $this->zip());
        $titles = array_column(json_decode($z->getFromName('backup.json'), true)['tracks'], 'title');
        $z->close();
        unlink($path);

        $this->assertSame(['Complete'], $titles);
    }

    public function test_the_second_download_is_a_zip_only_admins_get_and_leaves_no_temporary_file(): void
    {
        $this->ready('Turn it up');

        $r = $this->get(route('backup.download.tracks'));
        $r->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('agape-psalms-backup-with-tracks-2026-12-22.zip', $r->headers->get('content-disposition'));
        $this->assertCount(1, glob(Storage::disk('local')->path('tmp').'/backup-*.zip'));   // built for this download
        ob_start();
        $r->baseResponse->sendContent();   // what the web server does: stream it...
        ob_end_clean();
        $this->assertSame([], glob(Storage::disk('local')->path('tmp').'/backup-*.zip'));   // ...and the temporary file is gone

        foreach ([Role::Leader, Role::Editor, Role::Member] as $role) {
            $this->signIn($role);
            $this->get(route('backup.download.tracks'))->assertForbidden();
        }
    }

    // ---- putting it back -------------------------------------------------------------------------------------------

    public function test_a_zip_puts_the_tracks_back_after_they_are_gone_and_they_play(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $r = $this->ready('Amazing Grace', $song);
        $path = $this->zip();
        $before = $this->gone($r);

        $done = $this->restoreFrom($path);

        $this->assertSame(1, $done['tracks_added']);
        $new = SongRequest::whereHas('songs', fn ($q) => $q->whereKey($song->id))->first();
        $this->assertSame(RequestStatus::Ready, $new->status);
        $this->assertSame('[G]Hello there', $new->practice['lines'][0]['text']);
        $this->assertSame([['s' => 0, 'e' => 2.5, 'c' => 'G'], ['s' => 2.5, 'e' => 5, 'c' => 'D']], $new->chords);
        $this->assertSame([92, 'G', 0.25], [$new->tempo_bpm, $new->detected_key, $new->beat_offset]);
        foreach ($before as $stem => $bytes) {
            $this->assertSame($bytes, $this->bytes($new, $stem));
        }
        // and the app serves it
        $this->get(route('tracks.stem', [$new, 'vocals']))->assertOk();
        $this->assertSame([], glob(Storage::disk('local')->path("tracks/r{$new->id}").'/*.restoring'));
        unlink($path);
    }

    public function test_a_set_with_no_library_song_is_matched_by_title_and_left_unlinked(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();
        $this->gone($r);

        $this->restoreFrom($path);

        $new = SongRequest::firstWhere('title', 'Turn it up');
        $this->assertSame(0, $new->songs()->count());
        unlink($path);
    }

    public function test_adding_what_is_missing_keeps_the_tracks_that_are_here_and_replace_swaps_them(): void
    {
        $r = $this->ready('Turn it up', null, 'a');
        $path = $this->zip();
        $original = $this->bytes($r, 'vocals');
        Storage::disk('local')->put($r->tracks()->where('stem', 'vocals')->first()->path, 'NEWER AUDIO');
        $r->update(['tempo_bpm' => 120]);

        $done = $this->restoreFrom($path);
        $this->assertSame(1, $done['tracks_kept']);
        $this->assertSame('NEWER AUDIO', $this->bytes($r->fresh(), 'vocals'));
        $this->assertSame(120, $r->fresh()->tempo_bpm);

        $done = $this->restoreFrom($path, replace: true);
        $this->assertSame(1, $done['tracks_replaced']);
        $this->assertSame($original, $this->bytes($r->fresh(), 'vocals'));
        $this->assertSame(92, $r->fresh()->tempo_bpm);
        $this->assertSame(1, SongRequest::where('title', 'Turn it up')->count());   // the same request, not a second one
        $this->assertSame(6, $r->tracks()->count());
        unlink($path);
    }

    public function test_a_request_that_never_finished_is_completed_by_the_backup(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();
        $this->gone($r);
        $stuck = SongRequest::create(['title' => 'Turn it up', 'source' => 'link', 'status' => RequestStatus::Failed, 'failed_reason' => 'x']);

        $this->restoreFrom($path);

        $this->assertSame(RequestStatus::Ready, $stuck->fresh()->status);
        $this->assertNull($stuck->fresh()->failed_reason);
        $this->assertSame(6, $stuck->tracks()->count());
        unlink($path);
    }

    public function test_the_everyday_json_never_touches_tracks_even_if_it_lists_some(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();
        $z = new ZipArchive;
        $z->open($path);
        $json = $z->getFromName('backup.json');   // has a tracks list, but no audio is with it
        $z->close();
        unlink($path);
        $this->gone($r);

        $done = app(Backup::class)->restore(app(Backup::class)->parse($json), replace: false);

        $this->assertSame(0, $done['tracks_added']);
        $this->assertSame(0, SongRequest::count());
        $this->assertSame(0, app(Backup::class)->preview(app(Backup::class)->parse($json))['tracks']);
    }

    // ---- bad zips -------------------------------------------------------------------------------------------------------

    public function test_damaged_zips_are_refused_before_anything_is_written(): void
    {
        $r = $this->ready('Turn it up');
        $good = $this->zip();
        $z = new ZipArchive;
        $z->open($good);
        $json = json_decode($z->getFromName('backup.json'), true);
        $z->close();

        $make = function (callable $edit) use ($json): string {
            $copy = tempnam(sys_get_temp_dir(), 'bk').'.zip';
            $zip = new ZipArchive;
            $zip->open($copy, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $data = $edit($json, $zip);
            $zip->addFromString('backup.json', json_encode($data));
            $zip->close();

            return $copy;
        };
        $withStems = function (array $data, ZipArchive $zip, array $skip = [], ?string $short = null) {
            foreach ($data['tracks'][0]['stems'] as $s) {
                if (! in_array($s['stem'], $skip, true)) {
                    $zip->addFromString($s['file'], $s['stem'] === $short ? 'tiny' : str_repeat('x', $s['size']));
                }
            }

            return $data;
        };

        $cases = [
            'is missing the piano track' => $make(fn ($d, $zip) => $withStems($d, $zip, ['piano'])),
            'is not the size' => $make(fn ($d, $zip) => $withStems($d, $zip, [], 'vocals')),
            'something wrong in stems.' => $make(function ($d, $zip) use ($withStems) {
                array_pop($d['tracks'][0]['stems']);   // five

                return $withStems($d, $zip);
            }),
            'not a full set of six' => $make(function ($d, $zip) use ($withStems) {
                $d['tracks'][0]['stems'][1]['stem'] = $d['tracks'][0]['stems'][0]['stem'];   // six, but one twice

                return $withStems($d, $zip);
            }),
            'something wrong in stems > 1 > file' => $make(function ($d, $zip) use ($withStems) {
                $d['tracks'][0]['stems'][0]['file'] = '../../.env';   // a path out of the folder

                return $withStems($d, $zip);
            }),
            'something wrong in stems > 1 > mime' => $make(function ($d, $zip) use ($withStems) {
                $d['tracks'][0]['stems'][0]['mime'] = 'text/html';

                return $withStems($d, $zip);
            }),
        ];
        // a zip with no backup.json at all
        $empty = tempnam(sys_get_temp_dir(), 'bk').'.zip';
        $e = new ZipArchive;
        $e->open($empty, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $e->addFromString('readme.txt', 'hi');
        $e->close();
        $cases['no backup.json'] = $empty;
        // looks like a zip, is not
        $fake = tempnam(sys_get_temp_dir(), 'bk').'.zip';
        file_put_contents($fake, "PK\x03\x04 this is not really a zip");
        $cases['cannot be opened'] = $fake;

        $count = SongRequest::count();
        foreach ($cases as $why => $file) {
            try {
                app(BackupArchive::class)->read($file);
                $this->fail("accepted a zip that $why");
            } catch (InvalidBackup $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            } finally {
                @unlink($file);
            }
        }
        $this->assertSame($count, SongRequest::count());
        unlink($good);
    }

    public function test_a_restore_that_fails_after_some_audio_is_written_leaves_nothing_behind(): void
    {
        $a = $this->ready('First');
        $b = $this->ready('Second');
        $path = $this->zip();
        $this->gone($a);
        $this->gone($b);
        $disk = Storage::disk('local');
        $filesBefore = $disk->allFiles('tracks');

        try {
            $this->restoreFrom($path, edit: function ($d) {
                $d['tracks'][1]['title'] = null;   // the second set is refused by the database, after the first one's audio is staged

                return $d;
            });
            $this->fail('should have failed');
        } catch (QueryException) {
        }

        $this->assertSame(0, SongRequest::count());
        $this->assertSame(0, Track::count());
        $this->assertSame($filesBefore, $disk->allFiles('tracks'));   // no .restoring files, no half-made folders
        unlink($path);
    }

    public function test_replacing_never_loses_the_old_audio_when_the_restore_fails(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();
        $original = $this->bytes($r, 'drums');
        Storage::disk('local')->put($r->tracks()->where('stem', 'drums')->first()->path, 'MY CURRENT AUDIO');
        $other = $this->ready('Another');
        try {
            $this->restoreFrom($path, replace: true, edit: function ($d) {
                $d['tracks'][] = ['title' => null] + $d['tracks'][0];   // refused after the first set was staged

                return $d;
            });
        } catch (QueryException) {
        }

        $this->assertSame('MY CURRENT AUDIO', $this->bytes($r->fresh(), 'drums'));
        $this->assertNotSame($original, $this->bytes($r->fresh(), 'drums'));
        unlink($path);
    }

    // ---- the Settings page ------------------------------------------------------------------------------------------------

    public function test_settings_offers_the_second_download_with_what_it_will_hold(): void
    {
        $this->ready('Turn it up');

        $this->get('/settings')
            ->assertSee('Download with practice tracks')
            ->assertSee(route('backup.download.tracks'), false)
            ->assertSee('audio of 1 song');
    }

    public function test_choosing_a_zip_previews_its_tracks_and_restoring_brings_them_back(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $r = $this->ready('Amazing Grace', $song);
        $path = $this->zip();
        $this->gone($r);
        $upload = UploadedFile::fake()->createWithContent('backup.zip', file_get_contents($path));
        unlink($path);

        $c = Livewire::test(Index::class)->set('file', $upload);
        $c->assertSet('preview.tracks', 1)->assertSet('preview.tracks_new', 1)->assertSet('preview.tracks_here', 0)->assertDispatched('open-sheet', name: 'restore');
        $this->assertSame(0, SongRequest::count());   // only a preview so far

        $c->call('restore')->assertDispatched('toast')->assertDispatched('close-sheet');
        $this->assertSame(1, SongRequest::whereHas('songs', fn ($q) => $q->whereKey($song->id))->count());
        $this->assertSame(6, Track::count());
    }

    public function test_a_broken_zip_says_so_and_opens_nothing(): void
    {
        $fake = UploadedFile::fake()->createWithContent('backup.zip', "PK\x03\x04 not really a zip");

        Livewire::test(Index::class)->set('file', $fake)->assertSet('preview', null)->assertNotDispatched('open-sheet')
            ->assertDispatched('toast', message: 'That zip file cannot be opened. It may be damaged or only partly uploaded.');
    }

    public function test_the_command_line_restores_either_kind_from_a_file_on_the_server(): void
    {
        $r = $this->ready('Turn it up');
        $path = $this->zip();
        $this->gone($r);

        $this->artisan('backup:restore', ['file' => $path])->assertSuccessful();
        $this->assertSame(6, SongRequest::firstWhere('title', 'Turn it up')->tracks()->count());

        $this->artisan('backup:restore', ['file' => '/no/such/file.zip'])->assertFailed();
        unlink($path);
    }
}
