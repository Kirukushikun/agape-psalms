<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_at_the_front_door_sees_the_home_page(): void
    {
        $this->get('/')->assertRedirect('/welcome');
        $this->get('/welcome')->assertOk()
            ->assertSee('Every Sunday.', false)
            ->assertSee('data-install', false)
            ->assertSee('/manifest.webmanifest', false)
            ->assertSee(route('sign-in'));
    }

    public function test_the_screens_it_shows_exist(): void
    {
        $html = $this->get('/welcome')->getContent();
        preg_match_all('#/img/screens/([a-z-]+\.jpg)#', $html, $m);
        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $file) {
            $this->assertFileExists(public_path('img/screens/'.$file));
        }
    }

    public function test_other_links_still_ask_a_guest_to_sign_in(): void
    {
        $this->get('/setlists')->assertRedirect('/sign-in');
    }

    public function test_signed_in_people_can_still_open_it(): void
    {
        $this->signIn();
        $this->get('/welcome')->assertOk();
        $this->get('/')->assertOk();
    }
}
