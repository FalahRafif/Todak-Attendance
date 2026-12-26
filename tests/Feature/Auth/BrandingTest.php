<?php

namespace Tests\Feature\Auth;

use App\Support\Branding;
use Tests\TestCase;

class BrandingTest extends TestCase
{
    public function test_unknown_or_empty_flags_use_the_default_todak_brand(): void
    {
        foreach ([null, '', '   ', 'Laravel', 'Todak Attendance', 'todak', 'TODAK'] as $flag) {
            config(['branding.flag' => $flag]);

            $this->assertSame('todak', Branding::key(), 'bendera: '.var_export($flag, true));
            $this->assertSame('Todak Attendance', Branding::name());
        }
    }

    public function test_toktok_flag_selects_the_toktok_brand_ignoring_case_and_spaces(): void
    {
        foreach (['toktok', 'Toktok', ' TOKTOK '] as $flag) {
            config(['branding.flag' => $flag]);

            $this->assertSame('toktok', Branding::key());
            $this->assertSame('Toktok Attendance', Branding::name());
            $this->assertStringEndsWith('assets/brand/toktok/logo.png', Branding::logo());
            $this->assertStringEndsWith('assets/brand/toktok/logo-white.png', Branding::logoWhite());
            $this->assertStringEndsWith('assets/brand/toktok/favicon.png', Branding::favicon());
        }
    }

    public function test_login_page_shows_the_toktok_name_and_logo_when_flagged(): void
    {
        config(['branding.flag' => 'toktok']);

        $this->get(route('login'))->assertOk()
            ->assertSee('Toktok Attendance')
            ->assertSee('Masuk ke Toktok Attendance')
            ->assertSee('assets/brand/toktok/logo.png', false)
            ->assertSee('assets/brand/toktok/logo-white.png', false)
            ->assertDontSee('Todak Attendance')
            ->assertDontSee('icon_trans_2.png', false);
    }

    public function test_login_page_keeps_the_todak_name_and_logo_by_default(): void
    {
        config(['branding.flag' => null]);

        $this->get(route('login'))->assertOk()
            ->assertSee('Todak Attendance')
            ->assertSee('assets/etherno/public/icon_trans_2.png', false)
            ->assertDontSee('Toktok')
            ->assertDontSee('assets/brand/toktok', false);
    }

    public function test_every_brand_logo_file_exists(): void
    {
        foreach (config('branding.brands') as $key => $brand) {
            foreach (['logo', 'logo_white', 'favicon'] as $field) {
                $this->assertFileExists(public_path($brand[$field]), "$key: $field");
            }
        }
    }
}
