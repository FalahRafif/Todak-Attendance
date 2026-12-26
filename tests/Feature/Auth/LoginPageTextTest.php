<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginPageTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL; jalankan HANYA pada database uji terpisah (lihat tes HRD lain).
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();
    }

    public function test_login_page_spells_the_app_name_correctly_and_labels_the_email_field(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('Todak Attendance')->assertDontSee('Attendace')
            ->assertSee('placeholder="Masukkan email"', false)->assertDontSee('Masukan Password');
    }
}
