<?php

namespace Tests\Feature;

use App\Events\LiveStarted;
use App\Models\LiveSession;
use App\Models\Song;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LiveWithoutRealtimeTest extends TestCase
{
    public function test_going_live_works_when_the_realtime_server_is_down(): void
    {
        $this->seed(\Database\Seeders\DemoSeeder::class);
        $this->signIn();
        Event::listen(LiveStarted::class, fn () => throw new \RuntimeException('cURL error 7: Failed to connect to 127.0.0.1 port 8080'));

        $this->post(route('live.start'), ['song' => 'amazing-grace'])->assertRedirect();
        $this->assertSame(Song::firstWhere('slug', 'amazing-grace')->id, LiveSession::first()->song_id);
    }
}
