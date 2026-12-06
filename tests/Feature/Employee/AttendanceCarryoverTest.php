<?php

namespace Tests\Feature\Employee;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Reference;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Absen pulang setelah pergantian hari (mis. event sampai lewat tengah malam) harus
 * menutup absen masuk hari sebelumnya yang belum ditutup, bukan gagal.
 */
class AttendanceCarryoverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Employee $employee;

    private Shift $shift;

    private WorkLocation $location;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL/PostgreSQL (regexp_replace, information_schema),
        // jadi tes ini tidak dapat memakai SQLite bawaan phpunit.xml. RefreshDatabase menghapus semua
        // tabel: jalankan HANYA pada database uji terpisah, bukan database pengembangan, mis.
        // DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php vendor/bin/phpunit tests/Feature/Employee
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah; lihat catatan di setUp().');
        }

        parent::setUp();

        Storage::fake('public');

        $role = Role::query()->create(['uuid' => (string) Str::uuid(), 'name' => RoleName::Employee->value]);
        // UserFactory belum mengisi kolom uuid yang wajib, jadi diisi di sini.
        $this->user = User::factory()->create(['role_id' => $role->id, 'uuid' => (string) Str::uuid()]);
        $this->location = WorkLocation::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Kantor Uji',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius_meter' => 100,
        ]);
        $this->shift = Shift::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Shift Uji 08-17',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'late_tolerance_minutes' => 15,
            'is_overnight' => false,
        ]);
        $this->employee = Employee::query()->create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $this->user->id,
            'employee_number' => 'EMP-UJI-001',
            'full_name' => 'Karyawan Uji',
            'work_location_id' => $this->location->id,
            'shift_id' => $this->shift->id,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_check_out_after_midnight_closes_the_previous_day_open_attendance(): void
    {
        $open = $this->openAttendance('2026-12-05', '2026-12-05 08:05:00');
        $this->travelTo(Carbon::parse('2026-12-06 01:30:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-out.store'), $this->payload())
            ->assertRedirect(route('employee.attendance'))
            ->assertSessionHas('success');

        $open->refresh();
        $this->assertSame('2026-12-06 01:30:00', $open->check_out_at->format('Y-m-d H:i:s'));
        $this->assertSame(1045, $open->total_work_minutes); // 08:05 sampai 01:30 = 17 jam 25 menit
        $this->assertSame(0, $open->early_leave_minutes);
        $this->assertSame(1, Attendance::query()->count(), 'Tidak boleh membuat baris absensi baru untuk hari yang berganti.');
    }

    public function test_check_out_after_midnight_is_not_blocked_by_a_day_off_schedule_today(): void
    {
        $open = $this->openAttendance('2026-12-05', '2026-12-05 09:00:00'); // Sabtu: event
        EmployeeSchedule::query()->create([
            'uuid' => (string) Str::uuid(),
            'employee_id' => $this->employee->id,
            'schedule_date' => '2026-12-06', // Minggu: day off
            'is_day_off' => true,
        ]);
        $this->travelTo(Carbon::parse('2026-12-06 03:00:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-out.store'), $this->payload())
            ->assertSessionHas('success');

        $this->assertNotNull($open->refresh()->check_out_at);
    }

    public function test_todays_attendance_takes_priority_over_an_old_open_attendance(): void
    {
        $yesterday = $this->openAttendance('2026-12-05', '2026-12-05 10:00:00');
        $today = $this->openAttendance('2026-12-06', '2026-12-06 08:00:00');
        $this->travelTo(Carbon::parse('2026-12-06 17:30:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-out.store'), $this->payload())
            ->assertSessionHas('success');

        $this->assertNotNull($today->refresh()->check_out_at);
        $this->assertNull($yesterday->refresh()->check_out_at, 'Absen kemarin tetap terbuka untuk dikoreksi HRD.');
    }

    public function test_open_attendance_older_than_the_carryover_limit_is_not_closed(): void
    {
        $old = $this->openAttendance('2026-12-04', '2026-12-04 08:00:00');
        $this->travelTo(Carbon::parse('2026-12-06 01:30:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-out.store'), $this->payload())
            ->assertSessionHas('error', 'Absen masuk belum tercatat.');

        $this->assertNull($old->refresh()->check_out_at);
    }

    public function test_check_in_is_still_allowed_when_the_previous_day_is_still_open(): void
    {
        $this->openAttendance('2026-12-05', '2026-12-05 09:30:00');
        $this->travelTo(Carbon::parse('2026-12-06 08:00:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-in.store'), $this->payload())
            ->assertSessionHas('success');

        $this->assertSame(2, Attendance::query()->count());
        $this->assertNotNull(Attendance::query()->whereDate('attendance_date', '2026-12-06')->first());
    }

    public function test_dashboard_and_form_tell_the_employee_about_the_open_attendance(): void
    {
        $this->openAttendance('2026-12-05', '2026-12-05 08:05:00');
        $this->travelTo(Carbon::parse('2026-12-06 01:30:00'));

        $this->actingAs($this->user)
            ->get(route('employee.dashboard'))
            ->assertOk()
            ->assertSee('Absen pulang belum dilakukan');

        $this->actingAs($this->user)
            ->get(route('employee.attendance.check-out'))
            ->assertOk()
            ->assertSee('menutup absen masuk');
    }

    public function test_same_day_check_out_keeps_working_and_counts_early_leave(): void
    {
        $today = $this->openAttendance('2026-12-06', '2026-12-06 08:00:00');
        $this->travelTo(Carbon::parse('2026-12-06 16:00:00'));

        $this->actingAs($this->user)
            ->post(route('employee.attendance.check-out.store'), $this->payload())
            ->assertSessionHas('success');

        $today->refresh();
        $this->assertSame(480, $today->total_work_minutes);
        $this->assertSame(60, $today->early_leave_minutes);
    }

    private function openAttendance(string $date, string $checkInAt): Attendance
    {
        return Attendance::query()->create([
            'uuid' => (string) Str::uuid(),
            'employee_id' => $this->employee->id,
            'shift_id' => $this->shift->id,
            'work_location_id' => $this->location->id,
            'attendance_date' => $date,
            'check_in_at' => $checkInAt,
            'check_in_is_inside_radius' => true,
            'status_id' => Reference::query()->where('code', 'ATS_PRESENT')->value('id'),
        ]);
    }

    /** Titik GPS tepat di lokasi kerja, jadi selalu di dalam radius. */
    private function payload(): array
    {
        return [
            'photo_data' => 'data:image/jpeg;base64,'.base64_encode('foto-uji'),
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'gps_accuracy_meter' => 5,
        ];
    }
}
