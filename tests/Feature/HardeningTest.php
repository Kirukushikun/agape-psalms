<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Library\Index;
use App\Models\Song;
use App\Models\User;
use App\Services\Live;
use App\Services\PinSignIn;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Phase 9: what is not about one role: deactivated people, headers, uploads, direct links, the live operator, PINs. */
class HardeningTest extends TestCase
{
    public function test_a_deactivated_person_is_signed_out_on_their_next_request(): void
    {
        $user = $this->signIn(Role::Admin);
        $this->get('/')->assertOk();

        $user->update(['active' => false]);

        $this->get('/')->assertRedirect('/sign-in');
        $this->assertGuest();
        $this->getJson('/live/state')->assertUnauthorized();
    }

    public function test_every_response_carries_the_security_headers(): void
    {
        foreach (['/welcome', '/sign-in'] as $url) {
            $this->get($url)->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Permissions-Policy');
        }
        $this->signIn();
        $this->get('/')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('https://localhost/welcome')->assertHeader('Strict-Transport-Security');
    }

    public function test_uploads_are_for_signed_in_people_and_throttled(): void
    {
        $middleware = config('livewire.temporary_file_upload.middleware');
        $this->assertContains('auth', $middleware);
        $this->assertTrue(collect($middleware)->contains(fn ($m) => str_starts_with($m, 'throttle:')));
    }

    public function test_the_app_has_no_public_pages_but_the_front_door_sign_in_and_invites(): void
    {
        $open = ['welcome', 'sign-in', 'invite', 'scaffold.components', 'up'];
        foreach (app('router')->getRoutes() as $route) {
            $name = $route->getName();
            if (! in_array('GET', $route->methods()) || $route->uri() === '/' || str_starts_with($route->uri(), 'livewire') || str_starts_with($route->uri(), 'storage') || str_starts_with($route->uri(), 'broadcasting') || $route->uri() === 'up') {
                continue;
            }
            if (in_array($name, $open, true)) {
                continue;
            }
            $this->assertContains('auth', $route->gatherMiddleware(), "{$route->uri()} is open to guests");
        }
    }

    public function test_a_deleted_song_cannot_be_opened_by_its_old_link(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn(Role::Admin);
        $song = Song::firstWhere('slug', 'amazing-grace');
        $track = \App\Models\SongRequest::create(['title' => 'Amazing Grace', 'status' => 'ready', 'source' => 'upload']);
        $track->songs()->attach($song->id);
        $song->delete();
        $this->assertNotNull($track->fresh());   // a track outlives its song
        $this->assertSame(0, $track->fresh()->songs()->count());

        foreach (['', '/export', '/edit'] as $tail) {
            $this->get("/songs/amazing-grace$tail")->assertNotFound();
        }
    }

    public function test_the_live_operator_is_the_only_one_who_can_move_the_band_even_with_a_followers_session(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $mark = User::firstWhere('name', 'Mark');
        $follower = User::firstWhere('name', 'Ben');
        $song = Song::firstWhere('slug', 'amazing-grace');
        $live = app(Live::class);
        [$session] = $live->start($mark, $song);

        $this->actingAs($follower);
        // the screen's actions
        Livewire::test(\App\Livewire\Live\Operator::class, ['session' => $session->id])->call('go', 1)->assertReturned(false);
        Livewire::test(\App\Livewire\Live\Operator::class, ['session' => $session->id])->call('end');
        Livewire::test(\App\Livewire\Live\Operator::class, ['session' => $session->id])->call('handOver', $follower->id);
        $this->assertSame(0, $session->fresh()->current_section);
        // and the service itself
        foreach ([fn () => $live->section($session, $follower, 1), fn () => $live->song($session, $follower, 1), fn () => $live->end($session, $follower), fn () => $live->handOver($session, $follower, $follower)] as $call) {
            try {
                $call();
                $this->fail('A follower moved the live session.');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertTrue($session->fresh()->isLive());
        $this->assertSame($mark->id, $session->fresh()->operator_user_id);
        $this->get('/live/operator')->assertRedirect(route('live'));
    }

    public function test_pins_are_hashed_never_plain_and_only_four_to_six_digits_count(): void
    {
        $user = User::factory()->create(['pin_hash' => Hash::make('4821')]);
        $this->assertNotSame('4821', $user->pin_hash);
        $this->assertStringNotContainsString('4821', $user->pin_hash);
        $this->assertStringStartsWith('$', $user->pin_hash);

        $signIn = app(PinSignIn::class);
        foreach (['', '12', '1234567', 'abcd'] as $bad) {
            $this->assertNotSame('ok', $signIn->attempt($user, $bad)['status'], "'$bad' was accepted");
        }
        $this->assertGuest();
        \Illuminate\Support\Facades\RateLimiter::clear("pin:short:{$user->id}");
        foreach (['48 21', '4821 '] as $bad) {
            $this->assertNotSame('ok', $signIn->attempt($user, $bad)['status'], "'$bad' was accepted");
        }
        \Illuminate\Support\Facades\RateLimiter::clear("pin:short:{$user->id}");
        $this->assertSame('ok', $signIn->attempt($user, '4821')['status']);
    }

    public function test_sign_in_never_reveals_pins_or_hashes_in_what_the_browser_gets(): void
    {
        $user = User::factory()->create(['pin_hash' => Hash::make('4821')]);
        $this->get('/sign-in')->assertDontSee($user->pin_hash, false)->assertDontSee('pin_hash', false);
    }

    public function test_the_library_page_is_not_cached_for_the_next_person_on_a_shared_phone(): void
    {
        $this->signIn();
        $cache = (string) $this->get('/')->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringNotContainsString('public', $cache);
    }

    public function test_the_deleted_song_menu_target_cannot_be_forced_by_a_member(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn(Role::Member);
        Livewire::test(Index::class)->set('menu', 'amazing-grace')->call('deleteSong')->assertForbidden();
        $this->assertNotNull(Song::firstWhere('slug', 'amazing-grace'));
    }
}
