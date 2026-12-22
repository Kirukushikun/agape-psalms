<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScaffoldRoutesTest extends TestCase
{
    public static function routes(): array
    {
        return [
            'sign in' => ['/sign-in', 'Sign in'],
            'invite' => ['/invite/abc123', 'Invite'],
            'library' => ['/', 'Library'],
            'song chart' => ['/songs/amazing-grace', 'Song chart'],
            'chart editor' => ['/songs/amazing-grace/edit', 'Chart editor'],
            'setlists' => ['/setlists', 'Setlists'],
            'setlist song' => ['/setlists/1/2', 'Setlist song'],
            'tracks' => ['/tracks', 'Tracks'],
            'new split' => ['/tracks/new', 'New split'],
            'practice' => ['/songs/amazing-grace/practice', 'Practice'],
            'live operator' => ['/live/operator', 'Live · operator'],
            'live follower' => ['/live/follower', 'Live · band member'],
            'settings' => ['/settings', 'Settings'],
            'people' => ['/people', 'People'],
        ];
    }

    #[DataProvider('routes')]
    public function test_every_mockup_screen_has_a_route(string $url, string $title): void
    {
        $this->get($url)->assertOk()->assertSee($title, false)->assertSee('<symbol id="search"', false);
    }

    public function test_only_main_screens_show_the_tab_bar(): void
    {
        $this->get('/')->assertSee('class="tabbar', false);
        $this->get('/sign-in')->assertDontSee('class="tabbar', false);
        $this->get('/songs/x')->assertDontSee('class="tabbar', false);
    }
}
