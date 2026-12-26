<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class LandingPageTest extends TestCase
{
    public function test_toktok_brand_shows_the_landing_page_with_its_menus(): void
    {
        config(['branding.flag' => 'toktok']);

        $this->get('/')->assertOk()
            ->assertSee('Toktok Attendance')
            ->assertSee('href="#home"', false)
            ->assertSee('href="#cara-pakai"', false)
            ->assertSee('href="#faq"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('Todak');
    }

    public function test_default_brand_still_goes_straight_to_login(): void
    {
        config(['branding.flag' => null]);

        $this->get('/')->assertRedirect(route('login'));
    }
}
