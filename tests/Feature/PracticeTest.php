<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\Stem;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use Tests\TestCase;

class PracticeTest extends TestCase
{
    private Song $song;

    private SongRequest $track;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        $this->song = Song::where('slug', 'amazing-grace')->firstOrFail();
        $this->track = SongRequest::create(['title' => $this->song->title, 'requested_by' => auth()->id(), 'source' => 'upload', 'status' => 'ready']);
        $this->track->songs()->attach($this->song->id);
    }

    private function withStems(): void
    {
        foreach (Stem::cases() as $s) {
            Track::create(['song_request_id' => $this->track->id, 'stem' => $s, 'path' => 'x', 'size' => 1]);
        }
    }

    public function test_without_all_six_stems_it_sends_you_back_to_the_queue(): void
    {
        $this->get("/tracks/{$this->track->id}/practice")->assertRedirect(route('tracks'));
        Track::create(['song_request_id' => $this->track->id, 'stem' => Stem::Vocals, 'path' => 'x', 'size' => 1]);
        $this->get("/tracks/{$this->track->id}/practice")->assertRedirect();
        $this->get('/tracks/99999/practice')->assertNotFound();
    }

    public function test_the_page_has_the_player_lyrics_editor_and_the_stem_urls(): void
    {
        $this->withStems();
        $this->get("/tracks/{$this->track->id}/practice")->assertOk()
            ->assertSee('id="seek"', false)->assertDontSee('id="metBars"', false)->assertSee('id="pCount"', false)->assertSee('id="mixer"', false)
            ->assertSee('id="lyrs"', false)->assertSee('Practice lyrics')->assertSee('Timing')->assertSee('id="pPaste"', false)
            ->assertSee('id="kUp"', false)->assertSee('Amazing [G7]grace', false)
            ->assertSee(str_replace('/', '\/', route('tracks.stem', [$this->track, 'vocals'], false)), false);
    }

    public function test_practice_lyrics_start_as_a_copy_of_the_chart_with_no_times(): void
    {
        $this->withStems();
        $res = $this->get("/tracks/{$this->track->id}/practice");
        $this->assertStringContainsString('"t":null', $res->getContent());
    }

    public function test_an_editor_saves_timed_lyrics_and_the_page_serves_them_back(): void
    {
        $this->withStems();
        $body = ['lines' => [['text' => 'Amazing [G]grace', 't' => 12.34], ['text' => 'How sweet', 't' => 20]], 'marks' => [['type' => 'verse', 'at' => 0, 't' => null]]];
        $this->putJson(route('practice.save', $this->track), $body)->assertOk();
        $this->assertSame(12.3, $this->track->fresh()->practice['lines'][0]['t']);
        $this->get("/tracks/{$this->track->id}/practice")->assertSee('Amazing [G]grace', false)->assertSee('12.3', false);
        // the chart itself is untouched: practice lyrics are their own copy
        $this->assertNotEmpty($this->song->sections()->count());
    }

    public function test_saving_checks_the_shape_and_the_role(): void
    {
        $this->putJson(route('practice.save', $this->track), ['lines' => [['text' => 'x']], 'marks' => []])->assertUnprocessable();
        $this->putJson(route('practice.save', $this->track), ['lines' => [['text' => 'x', 't' => 1]], 'marks' => [['type' => 'nope', 'at' => 0]]])->assertUnprocessable();
        $this->putJson(route('practice.save', $this->track), ['lines' => [], 'marks' => [['type' => 'verse', 'at' => 5]]])->assertUnprocessable();

        $this->withStems();
        foreach ([Role::Member, Role::Editor] as $role) {     // editors edit charts, not practice lyrics
            $this->signIn($role);
            $this->putJson(route('practice.save', $this->track), ['lines' => [], 'marks' => []])->assertForbidden();
            $this->get("/tracks/{$this->track->id}/practice")->assertOk()->assertDontSee('id="lyEdit"', false);
        }
        $this->signIn(Role::Leader);
        $this->putJson(route('practice.save', $this->track), ['lines' => [], 'marks' => []])->assertOk();
        $this->get("/tracks/{$this->track->id}/practice")->assertSee('id="lyEdit"', false);
    }

    public function test_a_track_with_no_song_still_opens_practice(): void
    {
        $track = SongRequest::create(['title' => 'Alone', 'requested_by' => auth()->id(), 'source' => 'upload', 'status' => 'ready']);
        foreach (Stem::cases() as $s) {
            Track::create(['song_request_id' => $track->id, 'stem' => $s, 'path' => 'x', 'size' => 1]);
        }
        $this->get("/tracks/{$track->id}/practice")->assertOk()->assertSee('Alone')->assertDontSee('>Chart<', false);
    }

    public function test_the_song_menu_links_to_requesting_tracks(): void
    {
        $this->get('/songs/amazing-grace')->assertSee(route('tracks.new', ['title' => $this->song->title]), false);
    }

    public function test_the_chart_button_goes_straight_to_one_chart_and_asks_first_when_there_are_two(): void
    {
        $this->withStems();
        $one = $this->get("/tracks/{$this->track->id}/practice");
        $one->assertSee('href="'.route('songs.show', $this->song).'"', false)->assertDontSee('data-sheet="charts"', false);

        $other = Song::where('slug', '!=', 'amazing-grace')->firstOrFail();
        $this->track->songs()->attach($other->id);
        $two = $this->get("/tracks/{$this->track->id}/practice");
        $two->assertSee('data-sheet="charts"', false)->assertSee($other->title)->assertSee(route('songs.show', $other), false);
    }

    public function test_giving_a_reference_adds_a_chart_without_taking_the_track_from_another(): void
    {
        $other = Song::where('slug', '!=', 'amazing-grace')->firstOrFail();
        \Livewire\Livewire::test(\App\Livewire\Songs\Show::class, ['song' => $other])->call('toggleReference', $this->track->id);
        $this->assertSame(2, $this->track->songs()->count());
    }
}
