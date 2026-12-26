<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AttendanceImport;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\Reference;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\Hrd\FingerprintImportService;
use App\Services\Hrd\SawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Impor CSV ekspor dashboard fingerprint. Semua data di sini sintetis (nama dan jam rekaan), bukan data perusahaan.
 */
class FingerprintImportTest extends TestCase
{
    use RefreshDatabase;

    private Shift $shift;

    private WorkLocation $location;

    private FingerprintImportService $importer;

    /** @var array<int, string> */
    private array $files = [];

    protected function setUp(): void
    {
        // Sama seperti SawServiceTest: butuh MySQL pada database uji terpisah (RefreshDatabase menghapus semua tabel).
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();

        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);
        $this->shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Reguler', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'applicable_days' => 'weekday']);
        $this->importer = app(FingerprintImportService::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_rows_are_mapped_to_attendance_holidays_and_statuses_with_recomputed_lateness(): void
    {
        $satu = $this->makeEmployee('Karyawan Satu');
        $dua = $this->makeEmployee('Karyawan Dua');

        $summary = $this->importer->import($this->csv([
            ['2 Nov 2026', 'Karyawan Satu', '8:29', '17:29', '32340', '-', '1', '1', '1'],
            ['3 Nov 2026', 'karyawan  satu', '8:30', '17:31', '0', '-', '0', '1', '0'],   // tepat di batas: terlambat 0 menit
            ['4 Nov 2026', 'Karyawan Satu', '9:05', '-', '9', '-', '0', '0', '0'],          // tidak lengkap (hanya masuk)
            ['5 Nov 2026', 'Karyawan Satu', '-', '17:10', '17', '-', '0', '0', '0'],        // hanya pulang
            ['6 Nov 2026', 'Karyawan Satu', '-', '-', '0', '-', '0', '0', '0'],             // alpa: tidak disimpan
            ['9 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'WFH', '0', '0', '0'],
            ['10 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Dinas Luar', '0', '0', '1'],
            ['11 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Cuti', '0', '0', '0'],
            ['12 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Cuti Bersama', '0', '0', '0'],
            ['13 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Sakit', '0', '0', '0'],
            ['16 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Izin', '0', '0', '0'],
            ['17 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Libur Nasional', '0', '0', '0'],
            ['17 Nov 2026', 'Karyawan Dua', '-', '-', '0', 'Libur Nasional', '0', '0', '0'],
            ['18 Nov 2026', 'Karyawan Dua', '7:55', '17:20', '33900', '-', '1', '1', '1'],
            ['18 Nov 2026', 'Orang Lain', '8:00', '17:00', '32400', '-', '1', '1', '1'],
            ['19 Nov 2026', 'Karyawan Dua', '8:00', '17:00', '32400', 'Tugas Rahasia', '1', '1', '1'],
            ['tanggal rusak', 'Karyawan Dua', '8:00', '17:00', '32400', '-', '1', '1', '1'],
        ]), 'uji.csv');

        $this->assertSame(17, $summary['rows_total']);
        $this->assertSame(11, $summary['created']);
        $this->assertSame(3, $summary['skipped']);        // alpa + 2 baris libur
        $this->assertSame(3, $summary['rejected']);       // nama tidak dikenal, pengecualian tidak dikenal, tanggal rusak
        $this->assertSame(['Orang Lain'], $summary['unknown_names']);
        $this->assertSame(1, $summary['holidays_created']);
        $this->assertSame('2026-11-02', $summary['first_date']);
        $this->assertSame('2026-11-19', $summary['last_date']);
        $this->assertTrue(Holiday::query()->whereDate('holiday_date', '2026-11-17')->value('is_national_holiday'));

        $onTime = $this->row($satu, '2026-11-02');
        $this->assertSame('present', $onTime->status->description);
        $this->assertSame(0, (int) $onTime->late_minutes);
        $this->assertSame(540, (int) $onTime->total_work_minutes);
        $this->assertSame('fingerprint', $onTime->source);
        $this->assertSame('office', $onTime->checkInWorkMode->description);

        $boundary = $this->row($satu, '2026-11-03');
        $this->assertSame('late', $boundary->status->description);
        $this->assertSame(0, (int) $boundary->late_minutes);

        $this->assertSame('late', $this->row($satu, '2026-11-04')->status->description);
        $this->assertSame(35, (int) $this->row($satu, '2026-11-04')->late_minutes);
        $this->assertSame('incomplete', $this->row($satu, '2026-11-05')->status->description);
        $this->assertNull($this->row($satu, '2026-11-06'));
        $this->assertSame('wfh', $this->row($satu, '2026-11-09')->checkInWorkMode->description);
        $this->assertSame('business_trip', $this->row($satu, '2026-11-10')->checkInWorkMode->description);
        $this->assertSame('leave', $this->row($satu, '2026-11-11')->status->description);
        $this->assertSame('leave', $this->row($satu, '2026-11-12')->status->description);
        $this->assertSame('sick', $this->row($satu, '2026-11-13')->status->description);
        $this->assertSame('permission', $this->row($satu, '2026-11-16')->status->description);
        $this->assertSame(565, (int) $this->row($dua, '2026-11-18')->total_work_minutes);
        $this->assertSame(1, AttendanceImport::query()->count());

        // Metrik SAW dari hasil impor: 21 hari kerja - 1 libur = 20 terjadwal; cuti 2, sakit/izin 2; hadir 6 (2-5, WFH, dinas luar).
        $metrics = app(SawService::class)->calculateMonth(2026, 11)['rows'][$satu->id]['metrics'];
        $this->assertSame(20, $metrics['scheduled_days']);
        $this->assertSame(16, $metrics['required_days']);
        $this->assertSame(6, $metrics['present_days']);
        $this->assertSame(10, $metrics['absent_days']);
        $this->assertSame(2, $metrics['late_days']);
        $this->assertEqualsWithDelta(66.67, $metrics['late_day_rate'], 0.001);    // 2 dari 3 hari kerja kantor dengan absen masuk (2, 3, 4 November)
        $this->assertEqualsWithDelta(17.5, $metrics['late_minutes_avg'], 0.001);  // (0 + 35) / 2
        $this->assertSame(3, $metrics['incomplete_days']);                         // termasuk 1 hari WFH tanpa jam
        $this->assertSame(1, $metrics['offsite_days']);                            // dinas luar
    }

    public function test_wfh_rows_are_assessed_like_office_days_and_business_trips_are_not(): void
    {
        $satu = $this->makeEmployee('Karyawan Satu');
        $this->importer->import($this->csv([
            ['2 Nov 2026', 'Karyawan Satu', '10:00', '17:00', '25200', 'WFH', '0', '0', '0'],
            ['3 Nov 2026', 'Karyawan Satu', '10:00', '17:00', '25200', 'Dinas Luar', '0', '0', '0'],
        ]), 'uji.csv');

        $wfh = $this->row($satu, '2026-11-02');
        $this->assertSame('wfh', $wfh->checkInWorkMode->description);
        $this->assertSame('late', $wfh->status->description);
        $this->assertSame(90, (int) $wfh->late_minutes);

        $trip = $this->row($satu, '2026-11-03');
        $this->assertSame('present', $trip->status->description);
        $this->assertSame(0, (int) $trip->late_minutes);

        $metrics = app(SawService::class)->calculateMonth(2026, 11)['rows'][$satu->id]['metrics'];
        $this->assertSame(1, $metrics['late_days']);
        $this->assertSame(1, $metrics['checkin_office_days']);
        $this->assertSame(1, $metrics['offsite_days']);
    }

    public function test_dry_run_saves_nothing_and_reimport_updates_without_overwriting_app_attendance(): void
    {
        $satu = $this->makeEmployee('Karyawan Satu');
        $rows = [
            ['2 Nov 2026', 'Karyawan Satu', '8:10', '17:10', '0', '-', '1', '1', '1'],
            ['3 Nov 2026', 'Karyawan Satu', '8:40', '17:40', '0', '-', '0', '1', '0'],
            ['4 Nov 2026', 'Karyawan Satu', '-', '-', '0', 'Libur Nasional', '0', '0', '0'],
        ];

        $dry = $this->importer->import($this->csv($rows), 'uji.csv', true);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame(2, $dry['created']);
        $this->assertSame(0, Attendance::query()->count());
        $this->assertSame(0, Holiday::query()->count());
        $this->assertSame(0, AttendanceImport::query()->count());

        // Absensi yang dicatat aplikasi pada 3 November tidak boleh ditimpa.
        Attendance::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $satu->id, 'shift_id' => $this->shift->id, 'work_location_id' => $this->location->id, 'attendance_date' => '2026-11-03',
            'check_in_at' => '2026-11-03 08:05:00', 'check_out_at' => '2026-11-03 17:05:00', 'status_id' => $this->statusId('present')]);

        $first = $this->importer->import($this->csv($rows), 'uji.csv');
        $this->assertSame(1, $first['created']);
        $this->assertSame(['sudah ada absensi dari aplikasi (tidak ditimpa)' => 1, 'hari libur' => 1], $first['skip_reasons']);
        $this->assertSame('app', $this->row($satu, '2026-11-03')->source);

        $rows[0][2] = '8:45';
        $second = $this->importer->import($this->csv($rows), 'uji.csv');
        $this->assertSame(0, $second['created']);
        $this->assertSame(1, $second['updated']);
        $this->assertSame(2, Attendance::query()->count());
        $this->assertSame(15, (int) $this->row($satu, '2026-11-02')->late_minutes);
        $this->assertSame(1, Holiday::query()->count());
    }

    public function test_the_date_schedule_shift_is_used_for_lateness_and_duration(): void
    {
        $ramadan = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Ramadan', 'start_time' => '08:00:00', 'end_time' => '16:30:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'applicable_days' => 'weekday']);
        $satu = $this->makeEmployee('Karyawan Satu');
        EmployeeSchedule::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $satu->id, 'shift_id' => $ramadan->id, 'schedule_date' => '2026-11-02', 'is_day_off' => false]);

        $this->importer->import($this->csv([['2026-11-02', 'Karyawan Satu', '08:00', '16:30', '0', '-', '1', '1', '1']]), 'uji.csv');

        $row = $this->row($satu, '2026-11-02');
        $this->assertSame($ramadan->id, $row->shift_id);
        $this->assertSame(0, (int) $row->early_leave_minutes);
        $metrics = app(SawService::class)->calculateMonth(2026, 11)['rows'][$satu->id]['metrics'];
        $this->assertSame(0, $metrics['work_debt_minutes']);     // 510 menit = panjang shift Ramadan
    }

    public function test_a_file_without_the_required_columns_is_refused(): void
    {
        $path = $this->temporaryFile("Tanggal,Nama,Scan Masuk\n2 Nov 2026,Karyawan Satu,8:00\n");

        $this->expectException(\RuntimeException::class);
        $this->importer->import($path, 'salah.csv');
    }

    public function test_hrd_can_dry_run_and_import_through_the_page_but_employees_cannot(): void
    {
        $this->makeEmployee('Karyawan Satu');
        $hrd = $this->makeUser(RoleName::Hrd);
        $content = file_get_contents($this->csv([['2 Nov 2026', 'Karyawan Satu', '8:10', '17:10', '0', '-', '1', '1', '1']]));

        $this->actingAs($hrd)->get(route('hrd.attendance-imports'))->assertOk()->assertSee('Impor Absensi Fingerprint')->assertSee('Belum ada impor.');

        $this->actingAs($hrd)->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $content), 'dry_run' => 1])
            ->assertRedirect(route('hrd.attendance-imports').'#hasil-impor')->assertSessionHas('success');
        $this->assertSame(0, Attendance::query()->count());

        $this->actingAs($hrd)->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $content)])
            ->assertRedirect(route('hrd.attendance-imports').'#hasil-impor');
        $this->assertSame(1, Attendance::query()->count());
        $this->actingAs($hrd)->get(route('hrd.attendance-imports'))->assertOk()->assertSee('uji.csv')->assertDontSee('Belum ada impor.');

        $this->actingAs($hrd)->post(route('hrd.attendance-imports.store'), ['file' => UploadedFile::fake()->createWithContent('salah.csv', "a,b\n1,2\n")])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->makeUser(RoleName::Employee))->get(route('hrd.attendance-imports'))->assertForbidden();
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function csv(array $rows): string
    {
        $lines = ["\xEF\xBB\xBFTanggal,Nama,Scan Masuk,Scan Pulang,Durasi Kerja,Pengecualian,Datang Tepat Waktu,Sesuai Jam Kerja,Point"];
        foreach ($rows as $row) {
            $lines[] = implode(',', $row);
        }

        return $this->temporaryFile(implode("\n", $lines)."\n");
    }

    private function temporaryFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'fp');
        file_put_contents($path, $content);
        $this->files[] = $path;

        return $path;
    }

    private function row(Employee $employee, string $date): ?Attendance
    {
        return Attendance::query()->with(['status', 'checkInWorkMode'])->where('employee_id', $employee->id)->whereDate('attendance_date', $date)->first();
    }

    private function statusId(string $description): ?int
    {
        return Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', $description)->value('id');
    }

    private function makeUser(RoleName $role): User
    {
        $roleModel = Role::query()->firstOrCreate(['name' => $role->value], ['uuid' => (string) Str::uuid()]);

        return User::factory()->create(['role_id' => $roleModel->id, 'uuid' => (string) Str::uuid()]);
    }

    private function makeEmployee(string $name): Employee
    {
        return Employee::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $this->makeUser(RoleName::Employee)->id,
            'employee_number' => 'E-'.Str::upper(Str::random(5)),
            'full_name' => $name,
            'work_location_id' => $this->location->id,
            'shift_id' => $this->shift->id,
            'join_date' => '2026-01-01',
            'is_active' => true,
        ]);
    }
}
