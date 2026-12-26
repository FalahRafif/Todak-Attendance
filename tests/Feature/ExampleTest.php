<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Alamat awal hanya mengalihkan ke halaman login.
     */
    public function test_the_root_address_redirects_guests_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
