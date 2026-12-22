<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\Stem;
use App\Models\Song;
use App\Models\Track;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    private Song $song;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->song = Song::where('slug', 'amazing-grace')->firstOrFail();
    }

    private function withStems(): void
    {
        foreach (Stem::cases() as $s) {
            Track::create(['song_id' => $this->song->id, 'stem' => $s, 'path' => 'x', 'size' => 1]);
        }
    }

    public function test_without_all_six_stems_it_sends_you_to_ask_for_them(): void
    {
        $this->get('/songs/amazing-grace/practice')->assertRedirect(route('tracks.new', ['title' => $this->song->title]));
        Track::create(['song_id' => $this->song->id, 'stem' => Stem::Vocals, 'path' => 'x', 'size' => 1]);
        $this->get('/songs/amazing-grace/practice')->assertRedirect();
        $this->get('/songs/no-such-song/practice')->assertNotFound();
    }

    public function test_the_page_has_the_player_lyrics_editor_and_the_stem_urls(): void
    {
        $this->withStems();
        $this->get('/songs/amazing-grace/practice')->assertOk()
            ->assertSee('id="seek"', false)->assertSee('id="metBars"', false)->assertSee('id="mixer"', false)
            ->assertSee('id="lyrs"', false)->assertSee('Practice lyrics')->assertSee('Line timing')
            ->assertSee('id="kUp"', false)->assertSee('Amazing [G7]grace', false)
            ->assertSee(str_replace('/', '\/', route('tracks.stem', [$this->song, 'vocals'], false)), false);
    }

    public function test_practice_lyrics_start_as_a_copy_of_the_chart_with_no_times(): void
    {
        $this->withStems();
        $res = $this->get('/songs/amazing-grace/practice');
        $this->assertStringContainsString('"t":null', $res->getContent());
    }

    public function test_an_editor_saves_timed_lyrics_and_the_page_serves_them_back(): void
    {
        $this->withStems();
        $body = ['lines' => [['text' => 'Amazing [G]grace', 't' => 12.34], ['text' => 'How sweet', 't' => 20]], 'marks' => [['type' => 'verse', 'at' => 0, 't' => null]]];
        $this->putJson(route('practice.save', $this->song), $body)->assertOk();
        $this->assertSame(12.3, $this->song->fresh()->practice['lines'][0]['t']);
        $this->get('/songs/amazing-grace/practice')->assertSee('Amazing [G]grace', false)->assertSee('12.3', false);
        // the chart itself is untouched: practice lyrics are their own copy
        $this->assertNotEmpty($this->song->sections()->count());
    }

    public function test_saving_checks_the_shape_and_the_role(): void
    {
        $this->putJson(route('practice.save', $this->song), ['lines' => [['text' => 'x']], 'marks' => []])->assertUnprocessable();
        $this->putJson(route('practice.save', $this->song), ['lines' => [['text' => 'x', 't' => 1]], 'marks' => [['type' => 'nope', 'at' => 0]]])->assertUnprocessable();
        $this->putJson(route('practice.save', $this->song), ['lines' => [], 'marks' => [['type' => 'verse', 'at' => 5]]])->assertUnprocessable();

        $this->withStems();
        foreach ([Role::Member, Role::Editor] as $role) {     // editors edit charts, not practice lyrics
            $this->signIn($role);
            $this->putJson(route('practice.save', $this->song), ['lines' => [], 'marks' => []])->assertForbidden();
            $this->get('/songs/amazing-grace/practice')->assertOk()->assertDontSee('id="lyEdit"', false);
        }
        $this->signIn(Role::Leader);
        $this->putJson(route('practice.save', $this->song), ['lines' => [], 'marks' => []])->assertOk();
        $this->get('/songs/amazing-grace/practice')->assertSee('id="lyEdit"', false);
    }

    public function test_the_song_menu_links_to_requesting_tracks(): void
    {
        $this->get('/songs/amazing-grace')->assertSee(route('tracks.new', ['title' => $this->song->title]), false);
    }
}
