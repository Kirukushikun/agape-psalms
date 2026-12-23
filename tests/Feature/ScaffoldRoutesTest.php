<?php

namespace Tests\Feature;

use App\Enums\Stem;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScaffoldRoutesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
    }

    public static function routes(): array
    {
        return [
            'invite' => ['/invite/abc123', 'Invite'],
            'library' => ['/', 'Library'],
            'song chart' => ['/songs/amazing-grace', 'Song chart'],
            'chart editor' => ['/songs/amazing-grace/edit', 'Chart editor'],
            'setlists' => ['/setlists', 'Setlists'],
            'setlist song' => ['/setlists/1/2', 'Setlist song'],
            'tracks' => ['/tracks', 'Tracks'],
            'new split' => ['/tracks/new', 'New split'],
            'practice' => ['/tracks/1/practice', 'Practice'],
            'live (nobody)' => ['/live', 'Nobody is live'],
            'settings' => ['/settings', 'Settings'],
            'people' => ['/people', 'People'],
        ];
    }

    #[DataProvider('routes')]
    public function test_every_mockup_screen_has_a_route(string $url, string $title): void
    {
        if ($title === 'Practice') {   // the player needs a track with all six stems
            $req = SongRequest::create(['title' => 'Amazing Grace', 'status' => 'ready', 'source' => 'upload']);
            $req->songs()->attach(Song::where('slug', 'amazing-grace')->value('id'));
            foreach (Stem::cases() as $s) {
                Track::create(['song_request_id' => $req->id, 'stem' => $s, 'path' => 'x', 'size' => 1]);
            }
            $url = "/tracks/{$req->id}/practice";
        }
        $this->get($url)->assertOk()->assertSee($title, false)->assertSee('<symbol id="search"', false);
    }

    public function test_only_main_screens_show_the_tab_bar(): void
    {
        $this->get('/')->assertSee('class="tabbar', false);
        $this->get('/invite/x')->assertDontSee('class="tabbar', false);
        $this->get('/songs/x')->assertDontSee('class="tabbar', false);
    }

    public function test_component_gallery_renders_every_shared_component(): void
    {
        $this->get('/scaffold/components')->assertOk()
            ->assertSee('class="ib acc', false)      // icon button
            ->assertSee('class="pill acc', false)    // pill button
            ->assertSee('class="tag acc', false)     // tag
            ->assertSee('class="bav"', false)        // avatar
            ->assertSee('class="role"', false)       // role badge
            ->assertSee('class="seg"', false)        // segmented control
            ->assertSee('class="rng"', false)        // slider
            ->assertSee('class="seek"', false)       // seek line
            ->assertSee('class="slbar"', false)      // setlist progress
            ->assertSee('class="cb"', false)         // chord palette key
            ->assertSee('class="pad"', false)        // pin pad
            ->assertSee('class="empty"', false)      // empty state
            ->assertSee('role="dialog"', false);     // sheet
    }
}
