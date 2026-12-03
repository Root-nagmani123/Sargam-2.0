<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class SupportPageTest extends TestCase
{
    public function test_visitors_who_are_not_signed_in_can_read_the_support_page(): void
    {
        $this->get(route('support'))->assertOk()
            ->assertSee('External Communication with Academy')
            ->assertSee('href="tel:+911352222000"', false)
            ->assertSee('support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in')
            ->assertSee('href="'.route('privacy-policy').'"', false)
            ->assertSee('>Sign in</a>', false);
    }

    public function test_signed_in_users_see_it_inside_the_app_layout_with_a_menu_link(): void
    {
        $user = User::query()->first() ?? $this->markTestSkipped('No user to sign in as.');

        $this->actingAs($user)->get(route('support'))->assertOk()
            ->assertSee('Postal Address')
            ->assertSee('href="'.route('support').'"', false) // the profile-menu link in the app header
            ->assertDontSee('>Sign in</a>', false);           // not the guest shell
    }
}
