<?php

namespace Tests\Feature;

use App\Models\Setlist;
use App\Models\Song;
use App\Services\Setlists;
use App\Services\SongBook;
use Tests\TestCase;

class OfflineTest extends TestCase
{
    private Setlist $sunday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->sunday = Setlist::firstWhere('name', 'Sunday service');
    }

    private function manifest(?Setlist $s = null)
    {
        return $this->getJson(route('setlists.offline', $s ?? $this->sunday))->assertOk();
    }

    public function test_the_manifest_lists_every_page_a_phone_needs_to_use_the_setlist(): void
    {
        $id = $this->sunday->id;
        $m = $this->manifest()->assertHeader('Cache-Control', 'no-store, private')->json();

        $this->assertSame('Sunday service', $m['name']);
        $this->assertSame(4, $m['count']);
        $this->assertSame([
            "/setlists?s={$id}",
            "/setlists/{$id}/1", "/setlists/{$id}/2", "/setlists/{$id}/3", "/setlists/{$id}/4",
            '/songs/come-thou-fount', '/songs/holy-holy-holy', '/songs/amazing-grace', '/songs/it-is-well',
            '/',
        ], $m['urls']);

        // every one of them is a real page for this person
        foreach ($m['urls'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_urls_are_relative_so_they_work_on_any_host(): void
    {
        foreach ($this->manifest()->json('urls') as $url) {
            $this->assertStringStartsWith('/', $url);
            $this->assertStringNotContainsString('http', $url);
        }
    }

    public function test_the_version_changes_when_anything_on_the_saved_pages_would(): void
    {
        $v = fn () => $this->manifest()->json('version');
        $base = $v();
        $this->assertSame($base, $v(), 'stable when nothing changed');

        $svc = app(Setlists::class);
        $items = $this->sunday->items()->get();

        $svc->move($this->sunday, $items[3]->id, 0);
        $afterMove = $v();
        $this->assertNotSame($base, $afterMove);

        $svc->setKey($items[0]->fresh(), 'A');
        $afterKey = $v();
        $this->assertNotSame($afterMove, $afterKey);

        $this->travel(1)->minute();
        $svc->saveTransition($items[0]->fresh(), ['song_id' => $items[1]->song_id, 'key' => 'D'], ['from' => null, 'into' => 'Verse 1', 'style' => 'dom', 'custom' => '']);
        $afterTransition = $v();
        $this->assertNotSame($afterKey, $afterTransition);

        $this->travel(1)->minute();
        $song = Song::firstWhere('slug', 'amazing-grace');
        $chart = app(SongBook::class)->chart($song);
        app(SongBook::class)->replaceChart($song, $chart);   // even a save with no visible change makes phones fetch again
        $this->assertNotSame($afterTransition, $v());
    }

    public function test_adding_a_song_changes_the_version_and_the_page_list(): void
    {
        $before = $this->manifest()->json();
        app(Setlists::class)->addSong($this->sunday, Song::firstWhere('slug', 'oceans'));
        $after = $this->manifest()->json();

        $this->assertNotSame($before['version'], $after['version']);
        $this->assertContains('/songs/oceans', $after['urls']);
        $this->assertCount(count($before['urls']) + 2, $after['urls']);   // its setlist page and its chart
    }

    public function test_guests_and_unknown_setlists_get_nothing(): void
    {
        $this->manifest();                                // signed in: fine
        $this->getJson(route('setlists.offline', 9999))->assertNotFound();

        auth()->logout();
        $this->getJson(route('setlists.offline', $this->sunday))->assertUnauthorized();
    }

    public function test_the_service_worker_and_offline_page_are_served_from_the_site_root(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $sw = file_get_contents(public_path('sw.js'));

        // it must only ever touch GET requests, and must not store pages on its own
        $this->assertStringContainsString("if (req.method !== 'GET') return;", $sw);
        $this->assertStringContainsString('if (saved && res.ok && !res.redirected)', $sw);
    }

    public function test_pages_register_the_worker_and_sign_in_clears_what_was_kept(): void
    {
        $this->get('/setlists')->assertOk()->assertSee('Keep on this phone')->assertSee('x-data', false);
        $js = file_get_contents(resource_path('js/offline.js'));
        $this->assertStringContainsString("register('/sw.js')", $js);
        $this->assertStringContainsString("document.querySelector('.authwrap')) api.clear()", $js);
    }

    private function readyTrack(): \App\Models\SongRequest
    {
        $r = \App\Models\SongRequest::create(['title' => 'Offline One', 'requested_by' => auth()->id(), 'source' => 'upload', 'status' => 'ready']);
        foreach (\App\Enums\Stem::cases() as $stem) {
            \App\Models\Track::create(['song_request_id' => $r->id, 'stem' => $stem, 'path' => 'x', 'size' => 1000]);
        }

        return $r;
    }

    public function test_offline_mode_lists_every_page_the_practice_pages_and_the_audio(): void
    {
        $r = $this->readyTrack();
        $m = $this->getJson(route('offline.everything'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();

        $this->assertSame(\App\Models\Song::count(), $m['songs']);
        $this->assertSame(\App\Models\Setlist::count(), $m['setlists']);
        $this->assertSame(1, $m['tracks']);
        $this->assertSame(6000, $m['bytes']);
        $this->assertCount(6, $m['stems']);
        $this->assertContains("/tracks/{$r->id}/stems/vocals", array_column($m['stems'], 'url'));
        foreach (['/', '/setlists', '/songs/amazing-grace', "/tracks/{$r->id}/practice", "/setlists/{$this->sunday->id}/1"] as $page) {
            $this->assertContains($page, $m['pages']);
        }
        foreach ($m['pages'] as $url) {
            $this->assertStringStartsWith('/', $url);   // relative: works on any host
        }
    }

    public function test_the_offline_version_changes_when_a_song_or_a_track_changes(): void
    {
        $before = $this->getJson(route('offline.everything'))->json('version');
        $this->assertSame($before, $this->getJson(route('offline.everything'))->json('version'));

        $this->travel(5)->minutes();
        Song::first()->touch();
        $afterSong = $this->getJson(route('offline.everything'))->json('version');
        $this->assertNotSame($before, $afterSong);

        $this->readyTrack();
        $this->assertNotSame($afterSong, $this->getJson(route('offline.everything'))->json('version'));
    }

    public function test_offline_mode_is_for_signed_in_people_and_settings_offers_it(): void
    {
        $this->get(route('settings'))->assertOk()->assertSee('Offline mode')->assertSee('Include practice tracks');

        auth()->logout();
        $this->getJson(route('offline.everything'))->assertUnauthorized();
    }
}
