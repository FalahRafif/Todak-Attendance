<?php

namespace Tests\Feature\Helpers;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PanelRouteHelperTest extends TestCase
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

    public function test_panel_route_switches_admin_prefix_to_the_prefix_of_the_session_role(): void
    {
        $hrdRole = Role::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => RoleName::Hrd->value,
        ]);

        $user = User::factory()->create([
            'role_id' => $hrdRole->id,
        ]);

        $this->actingAs($user);
        session(['auth.role' => 'hrd']);
        $this->assertSame(route('hrd.dashboard'), panel_route('admin.dashboard'));

        session(['auth.role' => 'employee']);
        $this->assertSame(route('employee.dashboard'), panel_route('admin.dashboard'));

        session(['auth.role' => 'admin']);
        $this->assertSame(route('admin.dashboard'), panel_route('admin.dashboard'));
    }
}
