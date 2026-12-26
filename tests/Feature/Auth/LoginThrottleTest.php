<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password123';

    protected function setUp(): void
    {
        // Sama dengan LoginAccessTest: migrasi lama butuh MySQL pada database uji terpisah.
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();
    }

    public function test_login_is_blocked_after_five_failed_attempts_even_with_the_right_password(): void
    {
        $this->createAdmin('admin-throttle@example.com');

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => 'salah-'.$i])
                ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        }

        $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => self::PASSWORD])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('Terlalu banyak percobaan masuk', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_login_works_again_after_the_waiting_time(): void
    {
        $this->createAdmin('admin-throttle@example.com');

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => 'salah-'.$i]);
        }

        $this->travel(61)->seconds();

        $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => self::PASSWORD])
            ->assertRedirectToRoute('admin.dashboard');
        $this->assertAuthenticated();
    }

    public function test_successful_login_clears_the_failed_attempts_counter(): void
    {
        $this->createAdmin('admin-throttle@example.com');

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => 'salah-'.$i]);
        }

        $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => self::PASSWORD])
            ->assertRedirectToRoute('admin.dashboard');
        auth()->logout();

        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => 'salah-lagi-'.$i])
                ->assertSessionHasErrors(['email' => 'Email atau password salah.']);
        }
    }

    public function test_failed_attempts_for_one_email_do_not_block_another_email(): void
    {
        $this->createAdmin('admin-throttle@example.com');
        $this->createAdmin('admin-lain@example.com');

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login.post'), ['email' => 'admin-throttle@example.com', 'password' => 'salah-'.$i]);
        }

        $this->post(route('login.post'), ['email' => 'admin-lain@example.com', 'password' => self::PASSWORD])
            ->assertRedirectToRoute('admin.dashboard');
    }

    private function createAdmin(string $email): User
    {
        $role = Role::query()->where('name', RoleName::Admin->value)->first()
            ?? Role::query()->create(['uuid' => (string) Str::uuid(), 'name' => RoleName::Admin->value]);

        return User::factory()->create(['email' => $email, 'password' => self::PASSWORD, 'role_id' => $role->id]);
    }
}
