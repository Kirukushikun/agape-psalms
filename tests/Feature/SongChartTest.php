<?php

namespace Tests\Feature;

use App\Livewire\Songs\Show;
use App\Models\Song;
use App\Models\User;
use App\Models\UserSongSetting;
use App\Services\Chords;
use Livewire\Livewire;
use Tests\TestCase;

class SongChartTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
    }

    public function test_parse_splits_chords_over_text(): void
    {
        $this->assertSame([['G', 'Amazing '], ['G7', 'grace! How '], ['C', 'sweet']], Chords::parse('[G]Amazing [G7]grace! How [C]sweet'));
        $this->assertSame([['', 'Plain words']], Chords::parse('Plain words'));
        $this->assertSame([['', 'Intro '], ['G', ''], ['C', '']], Chords::parse('Intro [G][C]'));
    }

    public function test_transpose_moves_roots_and_bass_notes(): void
    {
        $this->assertSame('A', Chords::transpose('G', 2));
        $this->assertSame('Em7', Chords::transpose('Dm7', 2));
        $this->assertSame('G/B', Chords::transpose('F/A', 2));
        $this->assertSame('F#', Chords::transpose('G', -1));
        $this->assertSame('Gb', Chords::transpose('G', -1, true));
        $this->assertSame('Dsus4', Chords::transpose('Csus4', 2));
        $this->assertSame('Cadd9', Chords::transpose('Cadd9', 12));
    }

    public function test_steps_and_key_shifts(): void
    {
        $this->assertSame(2, Chords::steps('G', 'A'));
        $this->assertSame(10, Chords::steps('G', 'F'));
        $this->assertSame('Ab', Chords::shiftKey('G', 1)); // spelled with flats, as keys usually are
        $this->assertSame('Gb', Chords::shiftKey('G', -1));
        $this->assertSame('Bb', Chords::shiftKey('F', 5));
        $this->assertSame('A', Chords::shiftKey('G', 2));
    }

    public function test_transpose_line_keeps_the_words(): void
    {
        $this->assertSame('[A]Amazing [A7]grace', Chords::transposeLine('[G]Amazing [G7]grace', 2));
    }

    public function test_chart_page_renders_the_title_and_chords(): void
    {
        $this->get('/songs/amazing-grace')->assertOk()->assertSee('Amazing Grace')->assertSee('John Newton')->assertSee('Verse 3')
            ->assertSee('Key')->assertSee('Capo')->assertSee('Leader keys');
        $this->get('/songs/no-such-song')->assertNotFound();
    }

    public function test_each_song_opens_in_its_own_original_key(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'come-thou-fount')])->assertSet('key', 'D');
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'it-is-well')])->assertSet('key', 'C');
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'oceans')])->assertSet('key', 'G');
    }

    public function test_key_steppers_transpose_the_chart(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')])
            ->assertSeeHtml('<span class="ch">G7</span>')
            ->call('keyUp')->assertSet('key', 'Ab')->assertSeeHtml('<span class="ch">Ab7</span>')
            ->call('keyDown')->call('keyDown')->assertSet('key', 'Gb');
    }

    public function test_a_quick_key_and_capo_save_keeps_both(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')])
            ->call('quick', 'A', 2)->assertSet('key', 'A')->assertSet('capo', 2)->assertSeeHtml('<span class="ch">G7</span>')   // A with capo 2: G shapes
            ->call('quick', 'Zz', 12)->assertSet('key', 'A')->assertSet('capo', 7);
    }

    public function test_capo_shows_easier_shapes_without_changing_the_key(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')])
            ->call('useLeader', (string) User::firstWhere('name', 'Joy')->id)->assertSet('key', 'Bb')         // sounds in Bb
            ->call('capoUp')->call('capoUp')->call('capoUp')            // capo 3: play shapes in G
            ->assertSet('capo', 3)->assertSeeHtml('<span class="ch">G7</span>')
            ->call('capoDown')->call('capoDown')->call('capoDown')->call('capoDown')->assertSet('capo', 0);
    }

    public function test_capo_stops_at_7(): void
    {
        $c = Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')]);
        foreach (range(1, 9) as $_) {
            $c->call('capoUp');
        }
        $c->assertSet('capo', 7);
    }

    public function test_leader_key_moves_the_whole_chart_and_says_whose(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')])
            ->call('useLeader', (string) User::firstWhere('name', 'Mark')->id)->assertSet('key', 'F')->assertSet('who', (string) User::firstWhere('name', 'Mark')->id)
            ->assertSee("Mark's key", false)->assertSeeHtml('<span class="ch">Bb</span>')   // C in G becomes Bb in F
            ->call('useLeader', '')->assertSet('key', 'G')->assertSet('who', '');
    }

    public function test_unknown_leader_is_a_404(): void
    {
        Livewire::test(Show::class, ['song' => Song::firstWhere('slug', 'amazing-grace')])->call('useLeader', '9999')->assertNotFound();
    }

    public function test_my_key_and_capo_are_remembered_per_person_and_do_not_change_the_chart(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $me = auth()->user();

        Livewire::test(Show::class, ['song' => $song])->call('keyUp')->call('capoUp');
        $this->assertDatabaseHas('user_song_settings', ['user_id' => $me->id, 'song_id' => $song->id, 'key' => 'Ab', 'capo' => 1]);

        Livewire::test(Show::class, ['song' => $song])->assertSet('key', 'Ab')->assertSet('capo', 1);   // opens as I left it
        $this->assertSame('G', $song->fresh()->key);                                                        // the stored chart is untouched

        $this->signIn();                                                                                    // someone else sees the original
        Livewire::test(Show::class, ['song' => $song])->assertSet('key', 'G')->assertSet('capo', 0);

        auth()->login($me);
        Livewire::test(Show::class, ['song' => $song])->call('useLeader', '')->assertSet('key', 'G');
        $this->assertNull(UserSongSetting::where('user_id', $me->id)->first()->key);                         // back to original = no choice stored
    }

    public function test_editor_page_loads_the_chart_and_the_shared_editor(): void
    {
        $this->get('/songs/amazing-grace/edit')->assertOk()
            ->assertSee('Edit chart')->assertSee('id="edPhone"', false)->assertSee('edSheetSlot', false)
            ->assertSee('Amazing [G7]grace', false)   // the chart goes to the editor as ChordPro lines
            ->assertSee('"type":"verse"', false);     // and a marker at the start of each verse
        $this->get('/songs/no-such-song/edit')->assertNotFound();
    }

    private function track(string $title, ?int $songId = null, string $status = 'ready'): \App\Models\SongRequest
    {
        $r = \App\Models\SongRequest::create(['title' => $title, 'artist' => 'X', 'requested_by' => auth()->id(), 'source' => 'link', 'status' => $status]);
        $songId && $r->songs()->attach($songId);

        return $r;
    }

    public function test_an_admin_can_point_a_chart_at_several_tracks_and_unlink_one(): void
    {
        $song = Song::first();
        $a = $this->track('Studio version');
        $b = $this->track('Live version');

        $lw = Livewire::test(Show::class, ['song' => $song])
            ->call('toggleReference', $a->id)
            ->call('toggleReference', $b->id);
        $this->assertTrue($a->songs()->whereKey($song->id)->exists());
        $this->assertSame(2, $song->references()->count());
        $lw->assertSee('Studio version')->assertSee('Live version');

        $lw->call('toggleReference', $a->id);
        $this->assertFalse($a->songs()->whereKey($song->id)->exists());
        $this->assertSame(1, $song->references()->count());
    }

    public function test_only_an_admin_can_give_a_reference(): void
    {
        $song = Song::first();
        $t = $this->track('Nope');
        foreach (['Ana', 'Grace'] as $name) {   // an Editor and a Leader
            $this->actingAs(User::where('name', $name)->firstOrFail());
            Livewire::test(Show::class, ['song' => $song])->call('toggleReference', $t->id)->assertForbidden();
        }
        $this->assertNull($t->fresh()->song_id);
    }

    public function test_practice_lists_only_ready_references_and_is_disabled_without_any(): void
    {
        $song = Song::first();
        Livewire::test(Show::class, ['song' => $song])->assertSee('aria-disabled="true"', false)->assertDontSee('Pick the version');

        $this->track('Pending one', $song->id, 'pending');
        $ready = $this->track('Ready one', $song->id);
        $lw = Livewire::test(Show::class, ['song' => $song]);
        $lw->assertDontSee('aria-disabled="true"', false)->assertSee(route('practice', $ready), false);
        $this->assertStringNotContainsString('href="'.route('practice', $song->references()->where('title', 'Pending one')->first()).'"', $lw->html());
    }

    public function test_the_editor_has_chords_and_lyrics_tabs(): void
    {
        $this->get(route('songs.edit', 'amazing-grace'))
            ->assertOk()
            ->assertSee('data-tab="chords"', false)
            ->assertSee('data-tab="lyrics"', false)
            ->assertSee('lxList', false)
            ->assertDontSee('ChordPro view comes later', false);
    }

    public function test_a_lyrics_edit_saves_through_the_chart_route_with_its_chords(): void
    {
        $song = Song::where('slug', 'amazing-grace')->first();
        $flat = app(\App\Services\SongBook::class)->toFlat(app(\App\Services\SongBook::class)->chart($song));
        $flat['lines'][0] = '[G]Oh Amazing [G7]grace! How [C]sweet the [G]s[C]ound';

        $this->putJson(route('songs.chart.update', $song->slug), $flat)->assertOk();

        $this->assertStringContainsString('[G]Oh Amazing [G7]grace!', app(\App\Services\SongBook::class)->export($song->fresh()));
    }

    public function test_an_editor_sets_a_leader_key_for_anyone_on_the_team(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $this->signIn(\App\Enums\Role::Editor);
        $john = User::factory()->role(\App\Enums\Role::Member)->create(['name' => 'John Doe']);

        Livewire::test(Show::class, ['song' => $song])
            ->assertSee('Set a leader')->assertSee('Who leads it?')->assertSet('assignTo', 0)   // nobody chosen: not "me"
            ->assertSee('John Doe')                                                                // anyone can lead, whatever their role
            ->set('assignTo', $john->id)->set('assignAs', 'E')->call('assignKey')
            ->assertDispatched('toast')->assertSet('assignTo', 0)
            ->assertSeeHtml('<span class="kp">E</span>');

        $this->assertDatabaseHas('leader_keys', ['song_id' => $song->id, 'user_id' => $john->id, 'key' => 'E']);
        $this->assertDatabaseMissing('leader_keys', ['song_id' => $song->id, 'user_id' => auth()->id()]);   // nothing saved for me
        $this->assertNull(\App\Models\LeaderKey::where('user_id', $john->id)->value('last_used_at'));
    }

    public function test_the_key_on_screen_is_offered_and_nobody_chosen_saves_nothing(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $grace = User::firstWhere('name', 'Grace');

        $lw = Livewire::test(Show::class, ['song' => $song])->assertSet('assignAs', 'G')
            ->call('keyDown')->call('keyDown')->assertSet('assignAs', 'F');     // follows the key on screen
        $lw->call('keyDown')->assertSet('key', 'E')->assertSet('assignAs', 'E');
        $lw->call('assignKey')->assertDispatched('toast', message: 'Choose who leads it first.');
        $this->assertDatabaseCount('leader_keys', \App\Models\LeaderKey::count());

        $lw->set('assignTo', $grace->id)->call('assignKey');
        $this->assertSame('E', \App\Models\LeaderKey::where(['song_id' => $song->id, 'user_id' => $grace->id])->value('key'));
    }

    public function test_a_leader_key_can_be_removed(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $grace = User::firstWhere('name', 'Grace');
        \App\Models\LeaderKey::updateOrCreate(['song_id' => $song->id, 'user_id' => $grace->id], ['key' => 'A']);

        Livewire::test(Show::class, ['song' => $song])->call('useLeader', (string) $grace->id)->assertSet('who', (string) $grace->id)
            ->call('removeLeaderKey', $grace->id)->assertSet('who', '');
        $this->assertDatabaseMissing('leader_keys', ['song_id' => $song->id, 'user_id' => $grace->id]);
    }

    public function test_members_see_leader_keys_but_cannot_set_or_remove_them(): void
    {
        $song = Song::firstWhere('slug', 'amazing-grace');
        $grace = User::firstWhere('name', 'Grace');
        \App\Models\LeaderKey::updateOrCreate(['song_id' => $song->id, 'user_id' => $grace->id], ['key' => 'A']);
        $me = $this->signIn(\App\Enums\Role::Member);

        Livewire::test(Show::class, ['song' => $song])
            ->assertSee('Grace')->assertSeeHtml('<span class="kp">A</span>')
            ->assertDontSee('Set a leader')->assertDontSee('removeLeaderKey')
            ->call('useLeader', (string) $grace->id)->assertSet('key', 'A');   // and can show the song in that key

        Livewire::test(Show::class, ['song' => $song])->set('assignTo', $me->id)->call('assignKey')->assertForbidden();
        Livewire::test(Show::class, ['song' => $song])->call('removeLeaderKey', $grace->id)->assertForbidden();
        $this->assertDatabaseHas('leader_keys', ['song_id' => $song->id, 'user_id' => $grace->id]);
        $this->assertDatabaseMissing('leader_keys', ['user_id' => $me->id]);
    }
}
