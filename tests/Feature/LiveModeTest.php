<?php

namespace Tests\Feature;

use Tests\TestCase;

class LiveModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_operator_has_a_button_per_sung_section_with_repeats(): void
    {
        $r = $this->get('/live/operator')->assertOk()->assertSee('Morning Light')->assertSee('5 following')->assertSee('LIVE')->assertSee('End');
        // V1 · PC · C · V2 · PC · C · B · C
        $r->assertSeeInOrder(['data-i="0"', '>V1<', 'data-i="1"', '>PC<', 'data-i="2"', '>C<', 'data-i="3"', '>V2<', 'data-i="4"', '>PC<', 'data-i="5"', '>C<', 'data-i="6"', '>B<', 'data-i="7"', '>C<'], false);
        $this->assertSame(8, substr_count($r->getContent(), 'class="lsec"'));
    }

    public function test_follower_can_leave_and_has_no_section_buttons(): void
    {
        $this->get('/live/follower')->assertOk()->assertSee('Following Ana')->assertSee('Leave')->assertSee('song 2 of 4')
            ->assertDontSee('id="opDock"', false);
    }

    public function test_the_two_screens_are_separate_routes(): void
    {
        $this->assertNotSame(route('live.operator'), route('live.follower'));
    }
}
