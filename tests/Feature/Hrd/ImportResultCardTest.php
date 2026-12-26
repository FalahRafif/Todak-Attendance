<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImportResultCardTest extends TestCase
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

    public function test_dry_run_and_save_both_show_the_result_card_with_its_details(): void
    {
        $role = Role::query()->firstOrCreate(['name' => RoleName::Hrd->value], ['uuid' => (string) Str::uuid()]);
        $hrd = User::factory()->create(['role_id' => $role->id, 'uuid' => (string) Str::uuid()]);
        $content = "Tanggal,Nama,Scan Masuk,Scan Pulang,Pengecualian\n2 Jan 2026,Nama Tidak Dikenal,08:00,17:00,-\n";

        $this->actingAs($hrd)->followingRedirects()
            ->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $content), 'dry_run' => 1])
            ->assertOk()->assertSee('Hasil uji coba')->assertSee('Belum disimpan')->assertSee('Rincian hasil')->assertSee('Nama Tidak Dikenal');

        $this->actingAs($hrd)->followingRedirects()
            ->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $content), 'dry_run' => 0])
            ->assertOk()->assertSee('Impor tersimpan')->assertSee('Rincian hasil')->assertSee('id="hasil-impor"', false);

        $this->actingAs($hrd)
            ->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $content), 'dry_run' => 0])
            ->assertRedirect(route('hrd.attendance-imports').'#hasil-impor');
    }
}
