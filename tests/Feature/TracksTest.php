<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Enums\Stem;
use App\Livewire\Tracks\Index;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\Track;
use App\Services\SongBook;
use App\Services\SongRequests;
use App\Services\YouTubeAudio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TracksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function request(string $title = 'Doxology', string $source = 'link'): SongRequest
    {
        return app(SongRequests::class)->request(auth()->user(), $title, 'Ken', $source, 'https://youtu.be/dQw4w9WgXcQ')[0];
    }

    private function allStems(SongRequest $req): void
    {
        foreach (Stem::cases() as $s) {
            app(SongRequests::class)->attachStems(auth()->user(), $req, [$s->value => UploadedFile::fake()->createWithContent($s->value.'.mp3', str_repeat('a', 1000))]);
        }
    }

    public function test_the_queue_shows_each_state(): void
    {
        $this->signIn();
        $a = $this->request('Alpha');
        $b = $this->request('Bravo');
        $c = $this->request('Charlie');
        app(SongRequests::class)->claim(auth()->user());                  // Alpha: splitting
        $b->update(['status' => RequestStatus::Failed, 'failed_reason' => 'YouTube blocked it']);
        $this->allStems($c);

        $this->get('/tracks')->assertOk()->assertSee('Splitting now')->assertSee('Alpha')
            ->assertSee('Needs attention')->assertSee('YouTube blocked it')
            ->assertSee('Ready')->assertSee('6 stems')->assertSee(route('practice', $c), false);
    }

    public function test_a_track_and_a_song_only_reference_each_other(): void
    {
        $this->signIn(Role::Editor);
        $req = $this->request('Hidden One');
        $this->assertSame(0, $req->songs()->count());
        $this->assertSame(0, Song::count());

        // a song written later with the same title is linked to the track
        $song = app(SongBook::class)->create(['title' => 'Hidden One'], [['type' => 'verse', 'lines' => ['La la']]], auth()->user());
        $this->assertSame([$song->id], $req->songs()->pluck('songs.id')->all());
        // and asking for a song's tracks points the track at that song
        $other = app(SongBook::class)->create(['title' => 'Has Song'], [['type' => 'verse', 'lines' => ['x']]]);
        $this->assertSame([$other->id], $this->request('Has Song')->songs()->pluck('songs.id')->all());

        // deleting the song leaves the track
        $this->allStems($req);
        $song->delete();
        $this->assertSame(0, $req->fresh()->songs()->count());
        $this->assertSame(6, $req->fresh()->tracks()->count());
    }

    public function test_deleting_a_track_removes_its_stems_but_never_the_song(): void
    {
        $this->signIn(Role::Leader);
        $song = app(SongBook::class)->create(['title' => 'Kept'], [['type' => 'verse', 'lines' => ['x']]], auth()->user());
        $req = $this->request('Kept');
        $this->allStems($req);
        Storage::disk('local')->assertExists('tracks/r'.$req->id.'/vocals');
        Livewire::test(Index::class)->call('remove', $req->id)->assertDispatched('toast');
        $this->assertNotNull(Song::find($song->id));
        $this->assertSame(0, SongRequest::count());
        $this->assertSame(0, Track::count());
        $this->assertSame([], Storage::disk('local')->allFiles('tracks'));
    }

    public function test_a_track_being_split_cannot_be_deleted_and_ready_tracks_open_practice(): void
    {
        $this->signIn(Role::Leader);
        $busy = $this->request('Busy');
        app(SongRequests::class)->claim(auth()->user());
        Livewire::test(Index::class)->call('remove', $busy->id);
        $this->assertNotNull(SongRequest::find($busy->id));

        $ready = $this->request('Done');
        $this->allStems($ready);
        $this->get('/tracks')->assertSee('href="'.route('practice', $ready).'"', false)->assertDontSee('>Practice</a>', false);
    }

    public function test_new_split_route_opens_the_sheet(): void
    {
        $this->signIn();
        $this->get('/tracks/new')->assertOk()->assertSee("open-sheet', { name: 'new-split' }", false);
        $this->get('/tracks')->assertDontSee("open-sheet', { name: 'new-split' }", false);
    }

    public function test_a_member_can_ask_for_tracks_by_link_without_making_a_song(): void
    {
        $this->signIn(Role::Member);
        Livewire::test(Index::class)->call('setSource', 'link')->set('title', 'Doxology')->set('link', 'https://youtube.com/watch?v=abc')
            ->call('addToQueue')->assertHasNoErrors()->assertDispatched('close-sheet')->assertDispatched('toast')->assertSet('title', '');
        $this->assertSame('pending', SongRequest::first()->status->value);
        $this->assertSame('Doxology', SongRequest::first()->title);
        $this->assertSame(0, Song::count());   // asking for tracks makes no song
    }

    public function test_an_uploaded_file_is_stored_privately(): void
    {
        $this->signIn();
        Livewire::test(Index::class)->set('title', 'Doxology')->set('audio', UploadedFile::fake()->create('d.mp3', 200))
            ->call('addToQueue')->assertHasNoErrors();
        $req = SongRequest::first();
        $this->assertSame('upload', $req->source);
        Storage::disk('local')->assertExists($req->source_path);
    }

    public function test_validation(): void
    {
        $this->signIn();
        Livewire::test(Index::class)->call('addToQueue')->assertHasErrors(['title' => 'required'])->assertSee('Type the song title.');
        Livewire::test(Index::class)->set('title', 'X')->call('addToQueue')->assertHasErrors(['audio' => 'required']);
        Livewire::test(Index::class)->set('title', 'X')->set('audio', UploadedFile::fake()->create('a.pdf', 5))->call('addToQueue')->assertHasErrors('audio');
        Livewire::test(Index::class)->call('setSource', 'link')->set('title', 'X')->call('addToQueue')->assertHasErrors(['link' => 'required'])
            ->set('link', 'nope')->call('addToQueue')->assertHasErrors(['link' => 'url']);
    }

    public function test_a_song_already_requested_is_not_added_again(): void
    {
        $this->signIn();
        $this->request('Way Maker');
        Livewire::test(Index::class)->call('setSource', 'link')->set('title', 'way maker')->set('link', 'https://youtube.com/x')
            ->call('addToQueue')->assertHasErrors('title')->assertSee('already in In line');
        $this->assertSame(1, SongRequest::count());
    }

    public function test_try_again_puts_a_failed_request_back_in_line(): void
    {
        $this->signIn();
        $r = $this->request();
        $r->update(['status' => RequestStatus::Failed, 'failed_reason' => 'no']);
        Livewire::test(Index::class)->call('retry', $r->id)->assertDontSee('Needs attention');
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }

    public function test_a_member_cannot_retry_someone_elses_failed_request(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $r->update(['status' => RequestStatus::Failed, 'failed_reason' => 'no']);
        $this->signIn(Role::Member);
        Livewire::test(Index::class)->call('retry', $r->id)->assertForbidden();
        $this->assertSame(RequestStatus::Failed, $r->fresh()->status);
    }

    public function test_leaders_manage_anyones_request_and_editors_do_not(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $r->update(['status' => RequestStatus::Failed, 'failed_reason' => 'no']);

        $this->signIn(Role::Editor);
        Livewire::test(Index::class)->assertDontSee('Try again')->call('retry', $r->id)->assertForbidden();
        $this->assertSame(RequestStatus::Failed, $r->fresh()->status);

        $this->signIn(Role::Leader);
        Livewire::test(Index::class)->assertSee('Try again')->call('retry', $r->id);
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }

    public function test_stems_made_elsewhere_are_attached_and_the_request_is_ready_at_six(): void
    {
        $this->signIn();
        $req = $this->request('Own');
        app(SongRequests::class)->attachStems(auth()->user(), $req, ['vocals' => UploadedFile::fake()->create('v.mp3', 10)]);
        $this->assertNotSame(RequestStatus::Ready, $req->fresh()->status);
        $this->allStems($req->fresh());
        $this->assertSame(RequestStatus::Ready, $req->fresh()->status);
        $this->assertSame(6, $req->tracks()->count());
    }

    public function test_the_new_split_sheet_has_no_stems_tab(): void
    {
        $this->signIn(Role::Editor);
        Livewire::test(Index::class)->assertDontSee('I have stems');
    }

    public function test_stems_are_served_to_signed_in_people_only_with_range(): void
    {
        $this->signIn();
        $song = $this->request();
        $this->allStems($song);
        $this->get(route('tracks.stem', [$song, 'vocals']))->assertOk()->assertHeader('Accept-Ranges', 'bytes');
        $this->withHeader('Range', 'bytes=0-9')->get(route('tracks.stem', [$song, 'drums']))->assertStatus(206);
        $this->get("/tracks/{$song->id}/stems/kazoo")->assertNotFound();

        auth()->logout();
        $this->get(route('tracks.stem', [$song, 'vocals']))->assertRedirect('/sign-in');
    }

    // ---- the splitter protocol --------------------------------------------------------------

    public function test_the_splitter_runs_a_request_from_claim_to_ready(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $this->postJson(route('splitter.claim'))->assertOk()->assertJsonPath('id', $r->id)->assertJsonPath('title', 'Doxology');
        $this->postJson(route('splitter.heartbeat', $r), ['progress' => 40])->assertOk();
        $this->assertSame(40, $r->fresh()->progress);

        $this->postJson(route('splitter.complete', $r))->assertStatus(422);   // no stems yet
        foreach (Stem::cases() as $s) {
            $this->call('PUT', route('splitter.stem', [$r, $s->value]), [], [], [], ['CONTENT_TYPE' => 'audio/mpeg'], 'AUDIODATA')->assertOk();
        }
        $this->postJson(route('splitter.complete', $r))->assertOk();
        $this->assertSame(RequestStatus::Ready, $r->fresh()->status);
        $this->assertSame(6, $r->tracks()->count());
        Storage::disk('local')->assertExists('tracks/r'.$r->id.'/vocals');
    }

    public function test_a_stem_can_arrive_in_pieces_and_must_arrive_in_order(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $this->postJson(route('splitter.claim'))->assertOk();
        $url = fn (int $at, int $total) => route('splitter.stem', [$r, 'vocals']).'?at='.$at.'&total='.$total;
        $put = fn (string $u, string $body) => $this->call('PUT', $u, [], [], [], ['CONTENT_TYPE' => 'audio/ogg'], $body);

        $put($url(0, 10), 'abcd')->assertOk();
        $this->assertSame(0, $r->tracks()->count());                 // not whole yet
        $put($url(7, 10), 'hij')->assertStatus(422);                        // a piece is missing
        $put($url(4, 10), 'efghij')->assertOk();
        $this->assertSame(1, $r->tracks()->count());
        Storage::disk('local')->assertExists('tracks/r'.$r->id.'/vocals');
        Storage::disk('local')->assertMissing('tracks/r'.$r->id.'/vocals.part');
        $this->assertSame('abcdefghij', Storage::disk('local')->get('tracks/r'.$r->id.'/vocals'));
        $this->assertSame(10, $r->tracks()->first()->size);

        $put($url(0, 5), 'abcdefgh')->assertStatus(422);                    // longer than it said
        $put($url(0, 3), 'xyz')->assertOk();                                // sending the stem again replaces it
        $this->assertSame('xyz', Storage::disk('local')->get('tracks/r'.$r->id.'/vocals'));
    }

    public function test_claiming_takes_the_oldest_and_nothing_when_empty(): void
    {
        $this->signIn(Role::Admin);
        $this->postJson(route('splitter.claim'))->assertNoContent();
        $a = $this->request('Alpha');
        $this->request('Bravo');
        $this->postJson(route('splitter.claim'))->assertJsonPath('id', $a->id);
        $this->postJson(route('splitter.claim'))->assertJsonPath('title', 'Bravo');
        $this->postJson(route('splitter.claim'))->assertNoContent();
    }

    public function test_only_the_claimer_can_change_a_request(): void
    {
        $one = $this->signIn(Role::Admin);
        $r = $this->request();
        $this->postJson(route('splitter.claim'));
        $this->signIn(Role::Admin);
        $this->postJson(route('splitter.heartbeat', $r), ['progress' => 5])->assertStatus(409);
        $this->postJson(route('splitter.complete', $r))->assertStatus(409);
        $this->postJson(route('splitter.fail', $r), ['reason' => 'x'])->assertStatus(409);
        $this->assertSame(RequestStatus::Splitting, $r->fresh()->status);
    }

    public function test_fail_and_release(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $this->postJson(route('splitter.claim'));
        $this->postJson(route('splitter.fail', $r), ['reason' => 'No audio found'])->assertOk();
        $this->assertSame('No audio found', $r->fresh()->failed_reason);
        $this->postJson(route('splitter.fail', $r), ['reason' => 'again'])->assertStatus(409);

        app(SongRequests::class)->retry($r->fresh(), auth()->user());
        $this->postJson(route('splitter.claim'));
        $this->postJson(route('splitter.release', $r))->assertOk();
        $this->assertSame(RequestStatus::Pending, $r->fresh()->status);
    }

    public function test_a_quiet_claim_goes_back_in_line(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request();
        $this->postJson(route('splitter.claim'));
        $r->update(['claimed_at' => now()->subMinutes(6)]);
        $this->postJson(route('splitter.claim'))->assertJsonPath('id', $r->id);   // given back, then taken again
    }

    public function test_the_splitter_is_for_admins_and_audio_only_for_the_claimer(): void
    {
        foreach ([Role::Member, Role::Editor, Role::Leader] as $role) {
            $this->signIn($role);
            $this->postJson(route('splitter.claim'))->assertForbidden();
        }

        $this->signIn(Role::Admin);
        $r = $this->request('Up', 'upload');
        $r->update(['source_path' => 'sources/1.mp3']);
        Storage::disk('local')->put('sources/1.mp3', 'x');
        $this->get(route('splitter.audio', $r))->assertNotFound();           // not claimed by me
        $this->postJson(route('splitter.claim'));
        $this->get(route('splitter.audio', $r))->assertOk();
    }

    public function test_the_tracks_page_splits_for_admins_only_and_is_isolated_for_them(): void
    {
        foreach ([Role::Member, Role::Editor, Role::Leader] as $role) {
            $this->signIn($role);
            $this->get('/tracks')->assertOk()->assertDontSee('spSlot')->assertDontSee('Splits on this computer')
                ->assertHeaderMissing('Cross-Origin-Embedder-Policy');
            $this->get('/tracks/splitter')->assertNotFound();   // the separate Splitter page is gone
        }
        $this->signIn(Role::Admin);
        $this->get('/tracks')->assertOk()->assertSee('spSlot')->assertSee('Splits on this computer')->assertSee('Up to 10 minutes')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')->assertHeader('Cross-Origin-Embedder-Policy', 'credentialless');
    }

    public function test_an_admins_new_split_starts_on_this_computer_and_a_members_waits_in_line(): void
    {
        $this->signIn(Role::Admin);
        Livewire::test(Index::class)->set('title', 'Doxology')->set('source', 'link')->set('link', 'https://youtu.be/dQw4w9WgXcQ')
            ->call('addToQueue')->assertDispatched('split-now');

        $this->signIn(Role::Member);
        Livewire::test(Index::class)->set('title', 'Amazing Grace')->set('source', 'link')->set('link', 'https://youtu.be/aaaaaaaaaaa')
            ->call('addToQueue')->assertNotDispatched('split-now');
    }

    public function test_only_the_first_song_in_line_has_a_split_now_button_and_only_for_admins(): void
    {
        $this->signIn(Role::Admin);
        $first = $this->request('First');
        $this->request('Second');
        $this->request('Third');
        Livewire::test(Index::class)->assertSeeHtml('data-id="'.$first->id.'"')->assertSeeHtml('data-sp-run')
            ->assertSeeHtmlInOrder(['data-sp-run', 'Waiting', 'Waiting']);

        $this->signIn(Role::Member);
        Livewire::test(Index::class)->assertDontSeeHtml('data-sp-run');
    }

    public function test_a_claim_can_ask_for_one_request_and_a_split_here_hides_its_server_card(): void
    {
        $this->signIn(Role::Admin);
        $first = $this->request('First');
        $second = $this->request('Second');
        $this->postJson(route('splitter.claim'), ['id' => $second->id])->assertOk()->assertJsonPath('id', $second->id);
        $this->assertSame(RequestStatus::Pending, $first->fresh()->status);
        $this->postJson(route('splitter.claim'), ['id' => $second->id])->assertNoContent();   // already taken

        $card = 'wire:key="job-'.$second->id.'"';
        Livewire::test(Index::class)->assertSeeHtml($card)->assertSee('Get the audio')->assertSee('Compress and save');
        Livewire::test(Index::class)->set('localId', $second->id)->assertDontSeeHtml($card);
    }

    public function test_a_claim_names_where_to_get_the_audio(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Linked', 'link');
        $this->postJson(route('splitter.claim'))->assertJsonPath('youtube', route('splitter.youtube', $r))->assertJsonPath('audio', null);
    }

    public function test_a_claim_asks_for_lyrics_only_for_a_song_with_no_chart_and_no_practice_lyrics(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Bare');
        $this->postJson(route('splitter.claim'))->assertJsonPath('lyrics', route('practice.save', $r));

        $this->postJson(route('splitter.release', $r));
        $r->update(['practice' => ['marks' => [], 'lines' => [['text' => 'Hi', 't' => 1.0]]]]);
        $this->postJson(route('splitter.claim'))->assertJsonPath('lyrics', null);

        $this->postJson(route('splitter.release', $r));
        $r->update(['practice' => null]);
        app(SongBook::class)->create(['title' => 'Bare'], [['type' => 'verse', 'lines' => ['Praise God from whom all blessings flow']]]);
        $this->postJson(route('splitter.claim'))->assertJsonPath('lyrics', null);
    }

    public function test_the_splitter_saves_what_it_heard_and_the_player_gets_it(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Heard');
        $url = route('splitter.analysis', $r);
        $body = ['key' => 'G', 'bpm' => 72, 'offset' => 0.25, 'chords' => [['s' => 0, 'e' => 2.04, 'c' => 'G'], ['s' => 2.04, 'e' => 4, 'c' => 'Em']]];

        $this->putJson($url, $body)->assertStatus(409);                      // not claimed by me yet
        $this->postJson(route('splitter.claim'));
        $this->putJson($url, $body)->assertOk();
        $r->refresh();
        $this->assertSame('G', $r->detected_key);
        $this->assertSame(72, $r->tempo_bpm);
        $this->assertSame(0.25, $r->beat_offset);
        $this->assertEquals([['s' => 0, 'e' => 2, 'c' => 'G'], ['s' => 2, 'e' => 4, 'c' => 'Em']], $r->chords);

        $this->putJson($url, ['key' => 'H', 'chords' => []])->assertStatus(422);                       // not a key
        $this->putJson($url, ['key' => 'G', 'bpm' => 900, 'chords' => []])->assertStatus(422);          // not a tempo
        $this->putJson($url, ['chords' => [['s' => 0, 'e' => 1, 'c' => 'No chord']]])->assertStatus(422);
        $this->putJson($url, ['key' => null, 'bpm' => null, 'offset' => null, 'chords' => []])->assertOk();   // nothing heard
        $this->assertNull($r->fresh()->detected_key);
        $this->assertNull($r->fresh()->chords);
    }

    public function test_the_player_gets_the_heard_key_tempo_and_chords_and_the_ready_row_shows_them(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Heard');
        $r->update(['status' => RequestStatus::Ready, 'detected_key' => 'Em', 'tempo_bpm' => 96, 'beat_offset' => 0.5, 'chords' => [['s' => 0, 'e' => 2, 'c' => 'Em']]]);
        $this->allStems($r);

        $this->get(route('practice', $r))->assertOk()->assertSee('"beatOffset":0.5', false)->assertSee('"bpm":96', false)->assertSee('"key":"Em"', false)
            ->assertSee('"c":"Em"', false)->assertDontSee('id="chNow"', false);
        Livewire::test(Index::class)->assertSee('Em')->assertSee('96 BPM');
    }

    public function test_the_youtube_route_streams_the_audio_and_cleans_up(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Linked', 'link');
        $this->postJson(route('splitter.youtube', $r))->assertNotFound();   // not claimed yet
        $this->postJson(route('splitter.claim'));

        Process::fake(function ($process) {
            $dir = dirname(collect($process->command)->first(fn ($a) => str_contains($a, 'audio.%(ext)s')));
            file_put_contents($dir.'/audio.m4a', 'AUDIO');

            return Process::result($dir.'/audio.m4a'."\nA Title\nA Channel\n");
        });
        $res = $this->post(route('splitter.youtube', $r));
        $res->assertOk()->assertHeader('X-Title', 'A%20Title')->assertHeader('Content-Type', 'audio/mp4');
        $this->assertSame('AUDIO', $res->streamedContent());
        $this->assertSame([], glob(storage_path('app/private/youtube/*')) ?: []);   // deleted after sending
    }

    public function test_the_youtube_route_explains_a_refusal(): void
    {
        $this->signIn(Role::Admin);
        $r = $this->request('Linked', 'link');
        $this->postJson(route('splitter.claim'));
        Process::fake(['*' => Process::result('', "ERROR: Sign in to confirm you're not a bot", 1)]);
        $this->postJson(route('splitter.youtube', $r))->assertStatus(422)->assertJsonPath('message', 'YouTube is refusing downloads from this server right now. Upload the file instead.');
    }

    public function test_only_youtube_links_are_accepted(): void
    {
        $this->assertSame('dQw4w9WgXcQ', YouTubeAudio::videoId('https://youtu.be/dQw4w9WgXcQ?t=3'));
        $this->assertSame('dQw4w9WgXcQ', YouTubeAudio::videoId('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(YouTubeAudio::videoId('https://evil.example/watch?v=dQw4w9WgXcQ'));
        $this->assertNull(YouTubeAudio::videoId('--exec rm'));
    }
}
