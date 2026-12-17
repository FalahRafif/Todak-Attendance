<?php

namespace Tests\Feature\Auth;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleRouteAccessTest extends TestCase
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

    public function test_guest_is_redirected_when_accessing_internal_route(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirectToRoute('login');
    }

    public function test_employee_cannot_access_admin_or_hrd_routes(): void
    {
        $user = User::factory()->create(['role_id' => $this->createRole(RoleName::Employee)->id]);

        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('hrd.dashboard'))->assertForbidden();
    }

    public function test_admin_can_access_admin_route_but_hrd_cannot(): void
    {
        $adminUser = User::factory()->create(['role_id' => $this->createRole(RoleName::Admin)->id]);
        $hrdUser = User::factory()->create(['role_id' => $this->createRole(RoleName::Hrd)->id]);

        $this->actingAs($adminUser)->get(route('admin.dashboard'))->assertOk();

        auth()->logout();

        $this->actingAs($hrdUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($hrdUser)->get(route('hrd.dashboard'))->assertOk();
    }

    private function createRole(RoleName $roleName): Role
    {
        return Role::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => $roleName->value,
        ]);
    }
}
