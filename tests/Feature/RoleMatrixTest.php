<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\Stem;
use App\Livewire\Library\Index as Library;
use App\Livewire\Setlists\Index as Setlists;
use App\Livewire\Setlists\Show as SetlistSong;
use App\Livewire\Songs\Create;
use App\Livewire\Songs\Show as SongChart;
use App\Livewire\Tracks\Index as Tracks;
use App\Models\Setlist;
use App\Models\Song;
use App\Models\SongRequest;
use App\Models\User;
use App\Services\SongBook;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 9: every route and every Livewire action, once per role (and as a guest), against what the role may do.
 * Authorization lives in the gates and is re-checked in the actions; none of this depends on what the menu hides.
 */
class RoleMatrixTest extends TestCase
{
    private const GUEST = 'guest';

    /** Roles in the order of the expectation lists below. */
    private const ORDER = [self::GUEST, Role::Member, Role::Editor, Role::Leader, Role::Admin];

    private function as(Role|string $who): ?User
    {
        $this->app['auth']->forgetGuards();
        if ($who === self::GUEST) {
            return null;
        }
        $user = User::factory()->role($who)->create();
        $this->actingAs($user);

        return $user;
    }

    private function who(Role|string $who): string
    {
        return $who instanceof Role ? $who->value : $who;
    }

    /** @param list<int> $expect one status per role: guest, member, editor, leader, admin */
    private function matrix(string $label, array $expect, callable $call): void
    {
        $bad = [];
        foreach (self::ORDER as $i => $who) {
            $this->as($who);
            $got = $call()->getStatusCode();
            if ($got !== $expect[$i]) {
                $bad[] = $label.' as '.$this->who($who)." expected {$expect[$i]}, got $got";
            }
        }
        $this->assertSame([], $bad);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\DemoSeeder::class);
    }

    public function test_every_route_by_role(): void
    {
        $slug = 'amazing-grace';
        $setlist = Setlist::first();
        $req = SongRequest::create(['title' => 'Amazing Grace', 'status' => 'failed', 'source' => 'upload']);
        $req->songs()->attach(Song::firstWhere('slug', $slug)->id);

        // guest, member, editor, leader, admin
        $routes = [
            'library' => [302, 200, 200, 200, 200, fn () => $this->get('/')],
            'welcome' => [200, 200, 200, 200, 200, fn () => $this->get('/welcome')],
            'sign-in' => [200, 302, 302, 302, 302, fn () => $this->get('/sign-in')],
            'song' => [302, 200, 200, 200, 200, fn () => $this->get("/songs/$slug")],
            'song export' => [302, 200, 200, 200, 200, fn () => $this->get("/songs/$slug/export")],
            'new song' => [302, 403, 200, 200, 200, fn () => $this->get('/songs/new')],
            'chart editor' => [302, 403, 200, 200, 200, fn () => $this->get("/songs/$slug/edit")],
            'save chart' => [401, 403, 422, 422, 422, fn () => $this->putJson("/songs/$slug/chart", [])],
            'practice' => [302, 302, 302, 302, 302, fn () => $this->get("/tracks/{$req->id}/practice")],   // no tracks yet: sent to ask for them
            'save practice' => [401, 403, 403, 422, 422, fn () => $this->putJson("/tracks/{$req->id}/practice", [])],
            'setlists' => [302, 200, 200, 200, 200, fn () => $this->get('/setlists')],
            'setlist song' => [302, 200, 200, 200, 200, fn () => $this->get("/setlists/{$setlist->id}/1")],
            'setlist offline' => [401, 200, 200, 200, 200, fn () => $this->getJson("/setlists/{$setlist->id}/offline.json")],
            'tracks' => [302, 200, 200, 200, 200, fn () => $this->get('/tracks')],
            'new split' => [302, 200, 200, 200, 200, fn () => $this->get('/tracks/new')],
            'a stem' => [302, 404, 404, 404, 404, fn () => $this->get("/tracks/{$req->id}/stems/vocals")],
            'splitter claim' => [401, 403, 403, 403, 204, fn () => $this->postJson('/tracks/splitter/claim')],
            'live door' => [302, 200, 200, 200, 200, fn () => $this->get('/live')],
            'live state' => [401, 200, 200, 200, 200, fn () => $this->getJson('/live/state')],
            'start live' => [302, 403, 302, 302, 302, fn () => $this->post('/live/start', ['song' => $slug])],
            'settings' => [302, 200, 200, 200, 200, fn () => $this->get('/settings')],
            'people' => [302, 403, 403, 403, 200, fn () => $this->get('/people')],
        ];

        foreach ($routes as $label => $row) {
            $call = array_pop($row);
            $this->matrix($label, $row, $call);
        }
    }

    public function test_the_splitters_write_routes_are_admin_only_even_with_a_valid_request(): void
    {
        $this->as(Role::Admin);
        $song = Song::firstWhere('slug', 'amazing-grace');
        $req = SongRequest::create(['title' => 'T', 'requested_by' => User::first()->id, 'status' => 'pending', 'source' => 'upload']);
        $req->songs()->attach($song->id);

        foreach ([
            fn () => $this->postJson("/tracks/splitter/{$req->id}/heartbeat"),
            fn () => $this->postJson("/tracks/splitter/{$req->id}/complete"),
            fn () => $this->postJson("/tracks/splitter/{$req->id}/fail", ['reason' => 'x']),
            fn () => $this->postJson("/tracks/splitter/{$req->id}/release"),
            fn () => $this->postJson("/tracks/splitter/{$req->id}/youtube"),
            fn () => $this->get("/tracks/splitter/{$req->id}/audio"),
            fn () => $this->call('PUT', "/tracks/splitter/{$req->id}/stems/vocals", [], [], [], ['HTTP_ACCEPT' => 'application/json'], 'x'),
        ] as $i => $call) {
            foreach ([self::GUEST, Role::Member, Role::Editor, Role::Leader] as $who) {
                $this->as($who);
                $status = $call()->getStatusCode();
                $this->assertContains($status, [302, 401, 403], "splitter call #$i as ".$this->who($who)." got $status");
            }
        }
    }

    public function test_library_actions_by_role(): void
    {
        foreach ([Role::Member, Role::Editor, Role::Leader, Role::Admin] as $role) {
            $this->as($role);
            $song = app(SongBook::class)->create(['title' => 'Temp '.$role->value], []);
            $c = Livewire::test(Library::class)->set('menu', $song->slug);
            $role->canEditSongs() ? $c->call('deleteSong')->assertOk() : $c->call('deleteSong')->assertForbidden();
            $this->assertSame($role->canEditSongs(), Song::where('id', $song->id)->doesntExist(), 'delete as '.$role->value);
        }
    }

    public function test_setlist_actions_by_role(): void
    {
        $sunday = Setlist::first();
        $song = Song::firstWhere('slug', 'amazing-grace');
        foreach ([Role::Member, Role::Editor, Role::Leader, Role::Admin] as $role) {
            $this->as($role);
            $can = $role->canEditSongs();
            foreach (['startNew' => [], 'startEdit' => [$sunday->id], 'addSong' => [$sunday->id, $song->id]] as $action => $args) {
                $c = Livewire::test(Setlists::class)->call($action, ...$args);
                $can ? $c->assertOk() : $c->assertForbidden();
            }
            if (! $can) {   // deleting needs one chosen first; allowed roles are covered in SetlistsTest
                Livewire::test(Setlists::class)->call('deleteSetlist')->assertForbidden();
            }
            foreach (['removeTransition', 'saveTransition', 'removeFromSetlist'] as $action) {   // removing last: the list shrinks
                $c = Livewire::test(SetlistSong::class, ['setlist' => $sunday, 'position' => 1])->call($action);
                $can ? $c->assertOk() : $c->assertForbidden();
            }
        }
    }

    public function test_song_actions_by_role(): void
    {
        foreach ([Role::Member, Role::Editor, Role::Leader, Role::Admin] as $role) {
            $this->as($role);
            $can = $role->canEditSongs();
            $song = app(SongBook::class)->create(['title' => 'Song for '.$role->value], []);
            foreach (['openArrangement', 'delete'] as $action) {
                $c = Livewire::test(SongChart::class, ['song' => $song])->call($action);
                $can ? $c->assertOk() : $c->assertForbidden();
                $song = Song::find($song->id) ?? app(SongBook::class)->create(['title' => 'Again '.$role->value.$action], []);
            }
            $can ? Livewire::test(Create::class)->assertOk() : Livewire::test(Create::class)->assertForbidden();
        }
    }

    public function test_track_management_by_role(): void
    {
        $owner = User::factory()->role(Role::Member)->create();
        $song = Song::firstWhere('slug', 'amazing-grace');
        foreach ([Role::Member, Role::Editor, Role::Leader, Role::Admin] as $role) {
            $req = SongRequest::updateOrCreate(['title' => 'T'], [ 'requested_by' => $owner->id, 'status' => 'failed', 'failed_reason' => 'x', 'source' => 'upload']);
            $this->as($role);
            $c = Livewire::test(Tracks::class)->call('retry', $req->id);
            $role->canManageTracks() ? $c->assertOk() : $c->assertForbidden();
        }
    }

    public function test_a_partial_set_of_stems_is_not_served(): void
    {
        $req = SongRequest::create(['title' => 'Partial', 'status' => 'splitting', 'source' => 'upload']);
        $this->as(Role::Member);
        foreach (['vocals', 'drums'] as $stem) {
            $req->tracks()->create(['stem' => $stem, 'path' => "tracks/r{$req->id}/$stem", 'size' => 1, 'mime' => 'audio/ogg']);
        }
        $this->get("/tracks/{$req->id}/stems/vocals")->assertNotFound();
        $this->assertCount(6, Stem::cases());
    }
}
