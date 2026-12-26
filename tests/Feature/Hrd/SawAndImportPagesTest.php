<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SawAndImportPagesTest extends TestCase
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

    public function test_saw_and_import_pages_render_their_main_actions_for_hrd(): void
    {
        $role = Role::query()->firstOrCreate(['name' => RoleName::Hrd->value], ['uuid' => (string) Str::uuid()]);
        $hrd = User::factory()->create(['role_id' => $role->id, 'uuid' => (string) Str::uuid()]);

        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'monthly', 'year' => 2026, 'month' => 11]))->assertOk()
            ->assertSee('Peringkat Kedisiplinan')->assertSee('belum dihitung')->assertSee('Hitung periode ini');
        $this->actingAs($hrd)->get(route('hrd.saw.criteria'))->assertOk()
            ->assertSee('Kriteria dan Bobot')->assertSee('saw-weight-total', false)
            // K1 dihitung dari hari alpa (cost): arah metrik bukan arah rating
            ->assertSee('Makin kecil makin baik · satuan hari', false);
        $this->actingAs($hrd)->get(route('hrd.attendance-imports'))->assertOk()
            ->assertSee('Periksa berkas')->assertSee('Format berkas yang benar');
    }
}
