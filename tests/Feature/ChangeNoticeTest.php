<?php

namespace Tests\Feature;

use App\Events\ContentChanged;
use App\Livewire\Setlists\Index;
use App\Livewire\Setlists\Show as SetlistSong;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\User;
use App\Services\SongBook;
use App\Support\Revisions;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/** "Someone changed this": a change is saved, versioned, announced, and pages say which versions they show. */
class ChangeNoticeTest extends TestCase
{
    private Setlist $sunday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22');
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->sunday = Setlist::firstWhere('name', 'Sunday service');
    }

    public function test_a_setlist_change_is_announced_with_who_and_what(): void
    {
        Event::fake([ContentChanged::class]);

        Livewire::test(SetlistSong::class, ['setlist' => $this->sunday, 'position' => 1])->call('keyUp');

        Event::assertDispatched(ContentChanged::class, function (ContentChanged $e) {
            return $e->keys === ['setlist:'.$this->sunday->id, 'setlist:*']
                && $e->broadcastAs() === 'changed'
                && $e->broadcastWith()['name'] === auth()->user()->name
                && $e->broadcastWith()['by'] === auth()->id()
                && $e->broadcastWith()['title'] === 'Sunday service'
                && $e->broadcastWith()['gone'] === false;
        });
    }

    public function test_it_goes_out_on_the_live_channel_only_the_server_can_speak_on(): void
    {
        $e = new ContentChanged(['song:1', 'song:*'], ['v' => 1, 'by' => 2, 'name' => 'Grace', 'title' => 'X', 'gone' => false]);

        $this->assertSame('presence-live', $e->broadcastOn()[0]->name);
    }

    public function test_every_kind_of_setlist_edit_bumps_the_version(): void
    {
        $song = Song::whereNotIn('id', $this->sunday->items()->pluck('song_id'))->first();
        $key = 'setlist:'.$this->sunday->id;
        $first = $this->sunday->items()->orderBy('position')->first();
        $svc = app(\App\Services\Setlists::class);
        $last = 0;

        foreach ([
            'add' => fn () => $svc->addSong($this->sunday, $song),
            'move' => fn () => $svc->move($this->sunday, $first->id, 2),
            'key' => fn () => $svc->setKey($first->fresh(), 'A'),
            'leader' => fn () => $svc->setLeader($first->fresh(), null),
            'transition' => fn () => $svc->saveTransition($first->fresh(), ['song_id' => $song->id, 'key' => 'G'], ['from' => null, 'into' => 'Verse 1', 'style' => 'dom', 'custom' => '']),
            'remove transition' => fn () => $svc->removeTransition($first->fresh()),
            'remove song' => fn () => $svc->removeSong($first->fresh()),
        ] as $what => $do) {
            $do();
            $v = Revisions::read([$key])[$key]['v'] ?? 0;
            $this->assertGreaterThan($last, $v, "$what did not bump the setlist's version");
            $last = $v;
        }
    }

    public function test_saving_a_chart_bumps_the_songs_version_and_says_whose_it_was(): void
    {
        $song = Song::first();

        $this->put(route('songs.chart.update', $song->slug), ['lines' => ['[G]Hello'], 'marks' => [['type' => 'verse', 'at' => 0]]])->assertOk();

        $r = Revisions::read(['song:'.$song->id])['song:'.$song->id];
        $this->assertSame(auth()->id(), $r['by']);
        $this->assertSame($song->title, $r['title']);
        $this->assertFalse($r['gone']);
    }

    public function test_deleting_a_setlist_or_a_song_is_marked_gone_but_the_any_key_is_not(): void
    {
        Livewire::test(Index::class)->call('startEdit', $this->sunday->id)->call('deleteSetlist');
        $this->assertTrue(Revisions::read(['setlist:'.$this->sunday->id])['setlist:'.$this->sunday->id]['gone']);
        $this->assertFalse(Revisions::read(['setlist:*'])['setlist:*']['gone']);   // "a setlist changed", not "this one is gone"

        $song = Song::first();
        Livewire::test(\App\Livewire\Songs\Show::class, ['song' => $song])->call('delete');
        $this->assertTrue(Revisions::read(['song:'.$song->id])['song:'.$song->id]['gone']);
    }

    public function test_a_broken_realtime_server_never_fails_the_save(): void
    {
        Event::listen(ContentChanged::class, fn () => throw new \RuntimeException('cURL error 7: Failed to connect to 127.0.0.1 port 8080'));

        $song = Song::first();
        app(SongBook::class)->replaceChart($song, [['type' => 'verse', 'lines' => ['[C]Hi']]]);

        $this->assertSame('[C]Hi', $song->sections()->first()->lines()->first()->text);
        $this->assertGreaterThan(0, Revisions::read(['song:'.$song->id])['song:'.$song->id]['v']);   // phones still find it by asking
    }

    public function test_pages_carry_the_versions_they_were_drawn_from(): void
    {
        $song = Song::first();
        Revisions::bump('song', $song->id, $song->title);
        $v = Revisions::read(['song:'.$song->id])['song:'.$song->id]['v'];

        $this->get(route('songs.show', $song->slug))->assertSee(e(json_encode(['song:'.$song->id => $v])), false);
        $this->get(route('songs.edit', $song->slug))->assertSee('data-watch-editing', false);
        $this->get('/setlists')->assertSee(e('{"setlist:*":'), false);

        $page = $this->get("/setlists/{$this->sunday->id}/1")->getContent();
        $this->assertStringContainsString(e('"setlist:'.$this->sunday->id.'":'), $page);
        foreach ($this->sunday->items as $it) {
            $this->assertStringContainsString(e('"song:'.$it->song_id.'":'), $page);   // a chart change shows up in the setlist too
        }
        $this->assertStringContainsString('name="user-id"', $page);
    }

    public function test_a_phone_that_missed_the_broadcast_can_ask_what_changed(): void
    {
        $song = Song::first();
        Revisions::bump('song', $song->id, $song->title);

        $this->getJson('/changes?keys=song:'.$song->id.',setlist:*,nonsense,song:abc')
            ->assertOk()
            ->assertJsonPath('song:'.$song->id.'.title', $song->title)
            ->assertJsonMissingPath('nonsense')
            ->assertJsonMissingPath('song:abc');
    }

    public function test_asking_what_changed_needs_a_signed_in_active_person(): void
    {
        auth()->logout();
        $this->getJson('/changes?keys=song:1')->assertUnauthorized();

        $this->actingAs(User::factory()->create(['active' => false]));
        $this->assertContains($this->getJson('/changes?keys=song:1')->status(), [401, 403]);   // out, not served
    }
}
