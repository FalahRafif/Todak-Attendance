<?php

namespace Tests\Feature\Hrd;

use App\Models\Employee;
use App\Services\Hrd\SawService;
use Database\Seeders\SawSimulationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Seeder simulasi SAW (30 karyawan x 12 bulan, data sintetis) pada MySQL uji terpisah. RefreshDatabase menghapus semua
 * tabel, jadi tes ini hanya jalan bila DB_CONNECTION bukan sqlite dan nama database memuat "test":
 * DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php vendor/bin/phpunit tests/Feature/Hrd/SawSimulationSeederTest.php
 */
class SawSimulationSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah; lihat catatan kelas.');
        }
        if (! str_contains((string) getenv('DB_DATABASE'), 'test')) {
            $this->markTestSkipped('Nama database harus memuat "test" agar RefreshDatabase tidak menghapus database pengembangan.');
        }

        parent::setUp();

        Carbon::setTestNow('2026-12-06 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_seeder_creates_thirty_employees_with_twelve_months_of_data_and_is_idempotent(): void
    {
        $this->seed(SawSimulationSeeder::class);
        $first = $this->counts();

        $this->assertSame(30, $first['employees']);
        $this->assertSame(30, $first['users']);
        $this->assertSame(60, $first['balances']);
        $this->assertGreaterThan(6500, $first['attendances']);
        $this->assertGreaterThan(100, $first['leave_requests']);
        $this->assertSame(DB::table('leave_request_details')->count() > 0, true);
        $this->assertSame(0, DB::table('leave_request_details')->whereNull('attendance_id')->count(), 'Setiap rincian cuti menaut ke baris absensi');
        $this->assertGreaterThan(0, DB::table('employee_schedules')->where('is_day_off', true)->count());
        $this->assertSame(13, DB::table('holidays')->whereBetween('holiday_date', ['2025-12-01', '2026-11-30'])->whereRaw('DAYOFWEEK(holiday_date) BETWEEN 2 AND 6')->count());

        $this->seed(SawSimulationSeeder::class);

        $this->assertSame($first, $this->counts(), 'Menjalankan ulang menghasilkan jumlah yang sama (tanpa baris ganda)');
    }

    public function test_all_simulated_employees_share_one_office_and_reuse_the_existing_default_location(): void
    {
        $locationId = DB::table('work_locations')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Kantor Utama', 'address' => 'contoh', 'latitude' => -6.3894479, 'longitude' => 106.8262124, 'radius_meter' => 1000, 'is_default' => true, 'is_active' => true, 'delete_status' => false, 'created_at' => now(), 'updated_at' => now()]);

        $this->seed(SawSimulationSeeder::class);

        $this->assertSame([$locationId], DB::table('employees')->where('employee_number', 'like', 'SIM-%')->distinct()->pluck('work_location_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame([$locationId], DB::table('attendances')->distinct()->pluck('work_location_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame(1, DB::table('work_locations')->count(), 'Tidak ada lokasi baru dibuat');
        $this->assertSame(0, DB::table('holidays')->where('is_company_holiday', true)->count(), 'Cuti bersama tidak didaftarkan sebagai libur');
    }

    public function test_seeder_leaves_other_data_untouched(): void
    {
        $other = DB::table('users')->insertGetId(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'name' => 'Pengguna Lain', 'username' => 'lain', 'email' => 'lain@contoh.test', 'password' => 'x', 'delete_status' => false, 'created_at' => now(), 'updated_at' => now()]);

        $this->seed(SawSimulationSeeder::class);
        $this->seed(SawSimulationSeeder::class);

        $this->assertSame(1, DB::table('users')->where('id', $other)->count());
    }

    public function test_saw_assesses_all_thirty_employees_for_november_and_for_the_year(): void
    {
        $this->seed(SawSimulationSeeder::class);
        $saw = app(SawService::class);

        $month = $saw->calculateMonth(2026, 11);
        $year = $saw->calculateAnnual(2026, 11);

        $this->assertCount(30, $month['rows']);
        $this->assertCount(30, $year['rows']);
        $this->assertSame(1, min(array_column($month['rows'], 'rank_no')));
        foreach ($year['rows'] as $row) {
            $this->assertGreaterThan(0.0, $row['v']);
            $this->assertLessThanOrEqual(1.0, $row['v']);
        }
        // Karyawan baru (bergabung 2 Maret 2026) hanya dinilai sejak Maret: 9 bulan.
        $newHires = Employee::query()->whereDate('join_date', '2026-03-02')->pluck('id');
        $this->assertCount(2, $newHires);
        foreach ($newHires as $id) {
            $this->assertSame(9, $year['rows'][$id]['months_counted']);
        }
        $this->assertSame(12, collect($year['rows'])->max('months_counted'));
    }

    public function test_seeder_refuses_to_run_in_production(): void
    {
        // Dipanggil langsung: perintah db:seed sendiri meminta konfirmasi di production sebelum seeder berjalan.
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            (new SawSimulationSeeder())->run();
            $this->fail('Seeder harus menolak berjalan di production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('production', $exception->getMessage());
        }
        $this->assertSame(0, DB::table('employees')->where('employee_number', 'like', 'SIM-%')->count());
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'employees' => DB::table('employees')->where('employee_number', 'like', 'SIM-%')->count(),
            'users' => DB::table('users')->where('email', 'like', 'sim%@simulasi.test')->count(),
            'attendances' => DB::table('attendances')->count(),
            'leave_requests' => DB::table('leave_requests')->count(),
            'details' => DB::table('leave_request_details')->count(),
            'balances' => DB::table('leave_balances')->count(),
            'schedules' => DB::table('employee_schedules')->count(),
            'holidays' => DB::table('holidays')->count(),
        ];
    }
}
