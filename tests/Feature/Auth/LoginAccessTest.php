<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LoginAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL; RefreshDatabase menghapus semua tabel, jadi jalankan HANYA pada
        // database uji terpisah, mis. DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php artisan test
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();
    }

    public function test_admin_user_login_redirects_to_admin_dashboard_and_sets_role_session(): void
    {
        $adminRole = $this->createRole(RoleName::Admin);
        $password = 'password123';

        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => $password,
            'role_id' => $adminRole->id,
        ]);

        $response = $this->post(route('login.post'), [
            'email' => 'admin@example.com',
            'password' => $password,
        ]);

        $response->assertRedirectToRoute('admin.dashboard');
        $response->assertSessionHas('auth.role', 'admin');
        $this->assertAuthenticated();
    }

    public function test_hrd_and_employee_users_login_to_their_own_dashboards(): void
    {
        $password = 'password123';
        $cases = [
            [RoleName::Hrd, 'hrd@example.com', 'hrd.dashboard', 'hrd'],
            [RoleName::Employee, 'karyawan@example.com', 'employee.dashboard', 'employee'],
        ];

        foreach ($cases as [$roleName, $email, $dashboard, $prefix]) {
            User::factory()->create(['email' => $email, 'password' => $password, 'role_id' => $this->createRole($roleName)->id]);

            $this->post(route('login.post'), ['email' => $email, 'password' => $password])
                ->assertRedirectToRoute($dashboard)
                ->assertSessionHas('auth.role', $prefix);
            $this->assertAuthenticated();

            auth()->logout();
            $this->flushSession();
        }
    }

    public function test_user_with_a_role_outside_the_application_cannot_login(): void
    {
        $password = 'password123';
        $role = Role::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Customer']);

        User::factory()->create(['email' => 'customer@example.com', 'password' => $password, 'role_id' => $role->id]);

        $response = $this->from(route('login'))->post(route('login.post'), [
            'email' => 'customer@example.com',
            'password' => $password,
        ]);

        $response->assertRedirectToRoute('login');
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    private function createRole(RoleName $roleName): Role
    {
        return Role::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => $roleName->value,
        ]);
    }
}
