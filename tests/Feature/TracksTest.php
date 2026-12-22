<?php

namespace Tests\Feature;

use App\Livewire\Tracks\Index;
use Livewire\Livewire;
use Tests\TestCase;

class TracksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_it_shows_the_queue_in_its_sections(): void
    {
        $this->get('/tracks')->assertOk()->assertSee('Splitting now')->assertSee('Be Thou My Vision')->assertSee('62%')
            ->assertSee('Needs attention')->assertSee('Blessed Assurance')->assertSee('Failed')
            ->assertSee('In line')->assertSee('It Is Well')->assertSee('Second in line')
            ->assertSee('Ready')->assertSee('6 stems · 17 MB');
    }

    public function test_new_split_route_opens_the_sheet(): void
    {
        $this->get('/tracks/new')->assertOk()->assertSee("open-sheet', { name: 'new-split' }", false);
        $this->get('/tracks')->assertDontSee("open-sheet', { name: 'new-split' }", false);
    }

    public function test_adding_a_song_puts_it_in_line(): void
    {
        Livewire::test(Index::class)
            ->set('title', 'Doxology')->call('addToQueue')->assertHasNoErrors()
            ->assertDispatched('close-sheet')->assertDispatched('toast')
            ->assertSee('Doxology')->assertSet('title', '')
            ->assertCount('waiting', 3);
    }

    public function test_a_title_is_required(): void
    {
        Livewire::test(Index::class)->call('addToQueue')->assertHasErrors(['title' => 'required'])->assertSee('Type the song title.');
    }

    public function test_a_song_already_requested_or_split_is_not_added_again(): void
    {
        Livewire::test(Index::class)->set('title', 'way maker')->call('addToQueue')
            ->assertHasErrors('title')->assertSee('already in Ready')->assertCount('waiting', 2);
        Livewire::test(Index::class)->set('title', 'It Is Well')->call('addToQueue')->assertSee('already in In line');
        Livewire::test(Index::class)->set('title', 'Blessed Assurance')->call('addToQueue')->assertSee('already in Needs attention');
        Livewire::test(Index::class)->set('title', 'Be Thou My Vision')->call('addToQueue')->assertSee('already in Splitting now');
    }

    public function test_a_youtube_link_must_be_a_link(): void
    {
        Livewire::test(Index::class)->call('setSource', 'link')->set('title', 'Doxology')
            ->call('addToQueue')->assertHasErrors(['link' => 'required'])
            ->set('link', 'not a link')->call('addToQueue')->assertHasErrors(['link' => 'url'])
            ->set('link', 'https://youtube.com/watch?v=abc')->call('addToQueue')->assertHasNoErrors()->assertCount('waiting', 3);
    }

    public function test_try_again_moves_a_failed_song_back_into_line(): void
    {
        Livewire::test(Index::class)->call('retry', 0)
            ->assertCount('failed', 0)->assertCount('waiting', 3)->assertDontSee('Needs attention')
            ->call('retry', 5)->assertCount('waiting', 3);   // unknown row: ignored
    }

    public function test_ready_songs_link_to_practice(): void
    {
        $this->get('/tracks')->assertSee(route('practice', 'amazing-grace'), false);
    }
}
