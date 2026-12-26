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
            ->assertSee('href="#fitur"', false)
            ->assertSee('href="#tampilan"', false)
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

    public function test_landing_page_offers_the_demo_only_in_demo_mode(): void
    {
        config(['branding.flag' => 'toktok', 'demo.enabled' => false]);
        $this->get('/')->assertOk()->assertDontSee('Coba demo');

        config(['demo.enabled' => true]);
        $this->get('/')->assertOk()->assertSee('href="'.route('login').'#demo"', false);
    }

    public function test_login_page_links_back_to_the_landing_page_for_toktok_only(): void
    {
        config(['branding.flag' => 'toktok']);
        $this->get(route('login'))->assertOk()->assertSee('Kembali ke beranda');

        config(['branding.flag' => null]);
        $this->get(route('login'))->assertOk()->assertDontSee('Kembali ke beranda');
    }
}
