<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Exceptions\InvalidBackup;
use App\Livewire\Settings\Index;
use App\Models\LeaderKey;
use App\Models\Setlist;
use App\Models\SetlistSong;
use App\Models\Song;
use App\Models\User;
use App\Services\Backup;
use App\Services\SongBook;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** One file with every song and setlist, and the way back in. */
class BackupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22');
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
    }

    private function backup(): array
    {
        return app(Backup::class)->export();
    }

    private function upload(array|string $data): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('backup.json', is_string($data) ? $data : json_encode($data));
    }

    /** Everything the file promises to keep, in a shape two copies of the app can be compared by. */
    private function fingerprint(): array
    {
        $b = $this->backup();
        unset($b['exported_at']);

        return $b;
    }

    // ---- download ---------------------------------------------------------------------------------

    public function test_the_file_holds_every_song_and_setlist_with_what_makes_them_up(): void
    {
        $sunday = Setlist::firstWhere('name', 'Sunday service');
        $first = $sunday->items()->first();
        $first->update(['key_override' => 'A']);
        $b = $this->backup();

        $this->assertSame('agape-psalms', $b['app']);
        $this->assertSame(Song::count(), count($b['songs']));
        $this->assertSame(Setlist::count(), count($b['setlists']));

        $song = collect($b['songs'])->firstWhere('slug', 'amazing-grace');
        $this->assertSame(Song::firstWhere('slug', 'amazing-grace')->sections()->count(), count($song['chart']));
        $this->assertStringContainsString('[', implode('', $song['chart'][0]['lines']));   // chords stay in the lines

        $list = collect($b['setlists'])->firstWhere('name', 'Sunday service');
        $this->assertSame($sunday->items()->count(), count($list['songs']));
        $this->assertSame('A', $list['songs'][0]['key']);
        $this->assertSame('Grace', $list['leader']['name']);
    }

    public function test_the_download_is_a_json_file_named_for_the_day(): void
    {
        $r = $this->get(route('backup.download'));

        $r->assertOk()->assertHeader('content-disposition', 'attachment; filename=agape-psalms-backup-2026-12-22.json');
        $this->assertSame('agape-psalms', json_decode($r->streamedContent(), true)['app']);
        $this->assertDatabaseHas('activity', ['action' => 'backup.exported']);
    }

    public function test_only_admins_can_download_or_restore(): void
    {
        foreach ([Role::Leader, Role::Editor, Role::Member] as $role) {
            $this->signIn($role);
            $this->get(route('backup.download'))->assertForbidden();
            Livewire::test(Index::class)->set('file', $this->upload($this->backup()))->assertForbidden();
        }
    }

    // ---- round trip ----------------------------------------------------------------------------------

    public function test_a_backup_puts_everything_back_after_it_is_all_gone(): void
    {
        $sunday = Setlist::firstWhere('name', 'Sunday service');
        $item = $sunday->items()->first();
        app(\App\Services\Setlists::class)->setKey($item, 'A');
        $second = $sunday->items()->skip(1)->first();
        app(\App\Services\Setlists::class)->saveTransition($item->fresh(), ['song_id' => $second->song_id, 'key' => 'C'], ['from' => 'G', 'into' => 'Verse 1', 'style' => 'custom', 'custom' => 'D - G']);
        Song::first()->update(['arrangement' => [0, 0]]);
        $before = $this->fingerprint();
        $json = json_encode($this->backup());

        SetlistSong::query()->delete();
        Setlist::query()->delete();
        Song::query()->delete();
        $this->assertSame(0, Song::count());

        $done = app(Backup::class)->restore(app(Backup::class)->parse($json), replace: false);

        $this->assertSame(count($before['songs']), $done['songs_added']);
        $this->assertSame(count($before['setlists']), $done['setlists_added']);
        $this->assertEquals($before, $this->fingerprint());   // charts, keys, order, leaders, transitions, leader keys: identical
    }

    public function test_adding_what_is_missing_leaves_what_is_here_exactly_as_it_is(): void
    {
        $json = json_encode($this->backup());
        $song = Song::firstWhere('slug', 'amazing-grace');
        app(SongBook::class)->replaceChart($song, [['type' => 'verse', 'lines' => ['[G]MY LATER EDIT']]]);
        Song::firstWhere('slug', 'amazing-grace')->update(['title' => 'Renamed']);
        Setlist::firstWhere('name', 'New Year prayer night')->delete();   // this one is missing

        $done = app(Backup::class)->restore(app(Backup::class)->parse($json), replace: false);

        $this->assertSame(0, $done['songs_added']);
        $this->assertSame(Song::count(), $done['songs_kept']);
        $this->assertSame(1, $done['setlists_added']);   // the missing one came back
        $this->assertSame('Renamed', Song::firstWhere('slug', 'amazing-grace')->title);
        $this->assertSame('[G]MY LATER EDIT', Song::firstWhere('slug', 'amazing-grace')->sections()->first()->lines()->first()->text);
        $this->assertNotNull(Setlist::firstWhere('name', 'New Year prayer night'));
    }

    public function test_replacing_lets_the_backup_win_for_what_matches_and_deletes_nothing(): void
    {
        $json = json_encode($this->backup());
        $original = Song::firstWhere('slug', 'amazing-grace')->sections()->first()->lines()->first()->text;
        app(SongBook::class)->replaceChart(Song::firstWhere('slug', 'amazing-grace'), [['type' => 'verse', 'lines' => ['[G]EDITED']]]);
        $sunday = Setlist::firstWhere('name', 'Sunday service');
        $count = $sunday->items()->count();
        app(\App\Services\Setlists::class)->removeSong($sunday->items()->first());
        $extra = app(SongBook::class)->create(['title' => 'Brand new song'], [['type' => 'verse', 'lines' => ['[C]Hi']]], auth()->user());   // not in the backup

        $done = app(Backup::class)->restore(app(Backup::class)->parse($json), replace: true);

        $this->assertGreaterThan(0, $done['songs_replaced']);
        $this->assertSame($original, Song::firstWhere('slug', 'amazing-grace')->sections()->first()->lines()->first()->text);
        $this->assertSame($count, Setlist::firstWhere('name', 'Sunday service')->items()->count());
        $this->assertNotNull(Song::find($extra->id));   // a song that is not in the file is never deleted
    }

    public function test_people_are_matched_by_email_then_name_and_strangers_are_left_out(): void
    {
        $b = $this->backup();
        $grace = User::firstWhere('name', 'Grace');
        $grace->forceFill(['email' => 'grace@example.test'])->save();
        $b['setlists'][0]['leader'] = ['name' => 'Someone Else', 'email' => $grace->email];   // email wins over a different name
        $b['setlists'][1]['leader'] = ['name' => 'Nobody Here', 'email' => 'nobody@example.test'];
        $b['setlists'][2]['leader'] = ['name' => 'ana', 'email' => null];                          // name, any case
        Setlist::query()->delete();

        $parsed = app(Backup::class)->parse(json_encode($b));
        $this->assertSame(1, app(Backup::class)->preview($parsed)['people_missing']);
        app(Backup::class)->restore($parsed, replace: false);

        $this->assertSame($grace->id, Setlist::firstWhere('name', $b['setlists'][0]['name'])->leader_user_id);
        $this->assertNull(Setlist::firstWhere('name', $b['setlists'][1]['name'])->leader_user_id);
        $this->assertSame(User::firstWhere('name', 'Ana')->id, Setlist::firstWhere('name', $b['setlists'][2]['name'])->leader_user_id);
    }

    public function test_a_restore_that_goes_wrong_halfway_changes_nothing(): void
    {
        $parsed = app(Backup::class)->parse(json_encode($this->backup()));
        Song::query()->delete();
        Setlist::query()->delete();
        $parsed['songs'][3]['title'] = null;   // passed the checks (as if it had), but the database refuses it, three songs in

        $failed = false;
        try {
            app(Backup::class)->restore($parsed, replace: false);
        } catch (\Illuminate\Database\QueryException) {
            $failed = true;
        }

        $this->assertTrue($failed);
        $this->assertSame(0, Song::count());      // not even the songs written before the failure
        $this->assertSame(0, Setlist::count());
    }

    public function test_restoring_does_not_announce_every_song_only_the_ones_that_were_replaced(): void
    {
        \Illuminate\Support\Facades\Event::fake([\App\Events\ContentChanged::class]);
        $json = json_encode($this->backup());
        Song::query()->where('slug', '!=', 'amazing-grace')->delete();   // one song stays, the rest come back as new

        app(Backup::class)->restore(app(Backup::class)->parse($json), replace: true);

        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\ContentChanged::class, fn ($e) => in_array('song:'.Song::firstWhere('slug', 'amazing-grace')->id, $e->keys));
        \Illuminate\Support\Facades\Event::assertDispatchedTimes(\App\Events\ContentChanged::class, 4);   // 1 song + the 3 setlists, not all 19 songs
    }

    // ---- reading the file --------------------------------------------------------------------------

    public function test_files_that_are_not_backups_are_refused_with_a_reason(): void
    {
        $bad = [
            'not json at all' => 'not an Agape Psalms backup',
            '{"hello":"world"}' => 'not an Agape Psalms backup',
            json_encode(['app' => 'agape-psalms', 'format' => 99, 'songs' => [], 'setlists' => []]) => 'newer version',
            json_encode(['app' => 'agape-psalms', 'format' => 1, 'songs' => [['slug' => 'Bad Slug!', 'title' => 'x', 'key' => 'G', 'chart' => []]], 'setlists' => []]) => 'Song 1 ("x") has something wrong in slug',
            json_encode(['app' => 'agape-psalms', 'format' => 1, 'songs' => [['slug' => 'ok', 'title' => 'Fine', 'key' => 'H', 'chart' => []]], 'setlists' => []]) => 'Song 1 ("Fine") has something wrong in key',
            json_encode(['app' => 'agape-psalms', 'format' => 1, 'songs' => [['slug' => 'ok', 'title' => 'Fine', 'key' => 'G', 'chart' => [['type' => 'nonsense', 'lines' => []]]]], 'setlists' => []]) => 'in chart > 1 > type',
            json_encode(['app' => 'agape-psalms', 'format' => 1, 'songs' => [], 'setlists' => [['name' => 'L', 'date' => '2027-01-01', 'songs' => [['song' => 'ghost']]]]]) => 'uses a song ("ghost") that is not in the file',
        ];

        foreach ($bad as $content => $why) {
            try {
                app(Backup::class)->parse((string) $content);
                $this->fail("accepted: $content");
            } catch (InvalidBackup $e) {
                $this->assertStringContainsString($why, $e->getMessage());
            }
        }
    }

    public function test_a_setlist_may_point_at_a_song_that_is_already_here_but_not_in_the_file(): void
    {
        $b = $this->backup();
        $b['songs'] = [];
        $b['setlists'] = [['name' => 'Just songs I have', 'date' => '2027-03-01', 'songs' => [['song' => 'amazing-grace']]]];

        app(Backup::class)->restore(app(Backup::class)->parse(json_encode($b)), replace: false);

        $this->assertSame(1, Setlist::firstWhere('name', 'Just songs I have')->items()->count());
    }

    public function test_the_same_song_twice_in_a_setlist_is_kept_once(): void
    {
        $b = $this->backup();
        $b['setlists'] = [['name' => 'Twice', 'date' => '2027-03-02', 'songs' => [['song' => 'amazing-grace'], ['song' => 'amazing-grace']]]];

        app(Backup::class)->restore(app(Backup::class)->parse(json_encode($b)), replace: false);

        $this->assertSame(1, Setlist::firstWhere('name', 'Twice')->items()->count());
    }

    // ---- the Settings page -------------------------------------------------------------------------------

    public function test_the_settings_page_offers_backup_to_admins_only(): void
    {
        $this->get('/settings')->assertSee('Download a backup')->assertSee('Restore from a backup')->assertSee(route('backup.download'), false);

        $this->signIn(Role::Editor);
        $this->get('/settings')->assertDontSee('Download a backup');
    }

    public function test_choosing_a_file_shows_what_is_in_it_and_changes_nothing_until_confirmed(): void
    {
        $json = json_encode($this->backup());
        Setlist::firstWhere('name', 'Sunday service')->delete();
        $songs = Song::count();

        $c = Livewire::test(Index::class)->set('file', $this->upload($json));

        $c->assertSet('preview.songs', $songs)->assertSet('preview.setlists_new', 1)->assertSet('preview.setlists_here', 2)->assertDispatched('open-sheet', name: 'restore');
        $this->assertNull(Setlist::firstWhere('name', 'Sunday service'));   // still gone: only a preview so far

        $c->call('restore')->assertDispatched('toast')->assertDispatched('close-sheet')->assertSet('file', null)->assertSet('preview', null);
        $this->assertNotNull(Setlist::firstWhere('name', 'Sunday service'));
    }

    public function test_the_replace_choice_is_used_and_nothing_is_used_unless_asked(): void
    {
        $json = json_encode($this->backup());
        app(SongBook::class)->replaceChart(Song::firstWhere('slug', 'amazing-grace'), [['type' => 'verse', 'lines' => ['[G]EDITED']]]);

        Livewire::test(Index::class)->set('file', $this->upload($json))->assertSet('mode', 'add')->call('restore');
        $this->assertSame('[G]EDITED', Song::firstWhere('slug', 'amazing-grace')->sections()->first()->lines()->first()->text);

        Livewire::test(Index::class)->set('file', $this->upload($json))->set('mode', 'replace')->call('restore');
        $this->assertNotSame('[G]EDITED', Song::firstWhere('slug', 'amazing-grace')->sections()->first()->lines()->first()->text);
    }

    public function test_a_wrong_file_says_so_and_opens_nothing(): void
    {
        Livewire::test(Index::class)->set('file', $this->upload('this is a photo, not a backup'))
            ->assertSet('preview', null)->assertSet('file', null)->assertNotDispatched('open-sheet')->assertDispatched('toast', message: 'That is not an Agape Psalms backup file.');
    }

    public function test_leader_keys_come_back_with_their_people(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        LeaderKey::updateOrCreate(['song_id' => $song->id, 'user_id' => User::firstWhere('name', 'Grace')->id], ['key' => 'Bb']);
        $json = json_encode($this->backup());
        LeaderKey::query()->delete();

        app(Backup::class)->restore(app(Backup::class)->parse($json), replace: true);

        $this->assertSame('Bb', LeaderKey::where('song_id', $song->id)->where('user_id', User::firstWhere('name', 'Grace')->id)->value('key'));
    }
}
