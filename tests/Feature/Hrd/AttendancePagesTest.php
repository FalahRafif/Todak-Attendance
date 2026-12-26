<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Reference;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendancePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

    /** @var array<string, Employee> */
    private array $employees = [];

    private WorkLocation $location;

    private Shift $shift;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL; RefreshDatabase menghapus semua tabel, jadi jalankan HANYA pada
        // database uji terpisah, mis. DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php artisan test
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();

        Carbon::setTestNow('2026-12-17 09:00:00'); // Kamis
        $this->hrd = $this->user(RoleName::Hrd);
        $this->location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);
        $this->shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift 08-17', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'is_active' => true]);
        foreach (['Andi', 'Budi', 'Citra'] as $name) {
            $this->employees[$name] = Employee::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $this->user(RoleName::Employee)->id, 'employee_number' => 'E-'.$name, 'full_name' => $name,
                'work_location_id' => $this->location->id, 'shift_id' => $this->shift->id, 'join_date' => '2025-01-01', 'is_active' => true]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_daily_page_lists_every_active_employee_even_without_attendance(): void
    {
        $this->attendance('Andi', '2026-12-16', ['late_minutes' => 20]);

        $response = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16']))->assertOk();

        $this->assertSame(['Andi' => 'late', 'Budi' => 'missing_in', 'Citra' => 'missing_in'], $this->states($response));
    }

    public function test_filters_narrow_the_list_and_count_every_group(): void
    {
        $this->attendance('Andi', '2026-12-16', ['late_minutes' => 20]);
        $this->attendance('Budi', '2026-12-16', ['check_in_is_inside_radius' => false]);
        $this->attendance('Citra', '2026-12-16', ['check_out_at' => null]);

        $all = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16']))->assertOk();
        $this->assertSame(['all' => 3, 'not_checked_in' => 0, 'incomplete' => 1, 'late' => 1, 'outside_radius' => 1], $all->viewData('filterCounts'));
        $this->assertSame(['Andi' => 'late', 'Budi' => 'present', 'Citra' => 'missing_out'], $this->states($all));

        $expected = ['incomplete' => ['Citra' => 'missing_out'], 'late' => ['Andi' => 'late'], 'outside_radius' => ['Budi' => 'present'], 'not_checked_in' => []];
        foreach ($expected as $filter => $states) {
            $response = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16', 'filter' => $filter]))->assertOk();
            $this->assertSame($states, $this->states($response), $filter);
        }
    }

    public function test_missing_check_in_filter_finds_employees_without_attendance(): void
    {
        $this->attendance('Andi', '2026-12-16');

        $response = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16', 'filter' => 'not_checked_in']))->assertOk();

        $this->assertSame(['Budi' => 'missing_in', 'Citra' => 'missing_in'], $this->states($response));
    }

    public function test_old_menu_links_redirect_to_the_matching_filter(): void
    {
        $this->actingAs($this->hrd)->get(route('hrd.attendances.incomplete', ['date' => '2026-12-16']))
            ->assertRedirect(route('hrd.attendances', ['date' => '2026-12-16', 'filter' => 'incomplete']));
        $this->actingAs($this->hrd)->get(route('hrd.attendances.outside-radius'))
            ->assertRedirect(route('hrd.attendances', ['filter' => 'outside_radius']));
    }

    public function test_days_without_work_are_not_reported_as_missing(): void
    {
        Holiday::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Libur Uji', 'holiday_date' => '2026-12-15']);
        $expected = ['2026-12-12' => 'day_off', '2026-12-15' => 'holiday', '2026-12-17' => 'missing_in', '2026-12-18' => 'upcoming'];

        foreach ($expected as $date => $state) {
            $response = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => $date]))->assertOk();
            $this->assertSame([$state], array_values(array_unique($this->states($response))), $date);
        }
    }

    public function test_location_filter_still_finds_employees_without_attendance(): void
    {
        $other = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Cabang Uji', 'latitude' => -6.3, 'longitude' => 106.9, 'radius_meter' => 100]);
        $this->attendance('Andi', '2026-12-16', ['work_location_id' => $other->id]);

        $main = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16', 'work_location_id' => $this->location->id]))->assertOk();
        $this->assertSame(['Budi', 'Citra'], array_keys($this->states($main)));

        $branch = $this->actingAs($this->hrd)->get(route('hrd.attendances', ['date' => '2026-12-16', 'work_location_id' => $other->id]))->assertOk();
        $this->assertSame(['Andi'], array_keys($this->states($branch)));
    }

    public function test_dashboard_defaults_to_today_and_follows_the_selected_period(): void
    {
        $this->attendance('Andi', '2026-12-16', ['late_minutes' => 20]);
        $this->attendance('Budi', '2026-12-02', ['check_in_is_inside_radius' => false]);

        $today = $this->actingAs($this->hrd)->get(route('hrd.dashboard'))->assertOk()->assertSee('data-ka-date-range', false);
        $this->assertSame([0, 0, 0], [$today->viewData('attendanceCount'), $today->viewData('lateAttendances'), $today->viewData('outsideRadiusAttendances')]);

        $december = $this->actingAs($this->hrd)->get(route('hrd.dashboard', ['start_date' => '2026-12-01', 'end_date' => '2026-12-16']))->assertOk();
        $this->assertSame([2, 1, 1], [$december->viewData('attendanceCount'), $december->viewData('lateAttendances'), $december->viewData('outsideRadiusAttendances')]);
    }

    public function test_activity_calendar_shows_the_year_with_recorded_absences_once(): void
    {
        Holiday::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Tahun Baru', 'holiday_date' => '2026-01-01']);
        $this->attendance('Budi', '2026-03-10', ['status' => 'sick', 'check_in_at' => null, 'check_out_at' => null]);
        // pengajuan yang disetujui dan catatan absensinya menunjuk hari yang sama
        LeaveRequest::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $this->employees['Citra']->id,
            'leave_type_id' => Reference::query()->where('group_id', 'LEAVE_TYPE')->where('description', 'annual_leave')->value('id'),
            'start_date' => '2026-03-12', 'end_date' => '2026-03-12', 'total_days' => 1, 'reason' => 'uji',
            'status_id' => Reference::query()->where('description', 'approved')->value('id')]);
        $this->attendance('Citra', '2026-03-12', ['status' => 'leave', 'check_in_at' => null, 'check_out_at' => null]);

        $response = $this->actingAs($this->hrd)->get(route('hrd.activity-calendar'))->assertOk()
            ->assertSee('data-ka-date-range', false)->assertSee("var rangeStart='2026-01-01';", false)->assertSee("var rangeEnd='2027-01-01';", false);
        $this->assertEqualsCanonicalizing(['2026-01-01', '2026-03-10', '2026-03-12'], $response->viewData('events')->pluck('start')->all());

        $april = $this->actingAs($this->hrd)->get(route('hrd.activity-calendar', ['start_date' => '2026-04-01', 'end_date' => '2026-04-30']))->assertOk();
        $this->assertCount(0, $april->viewData('events'));
    }

    public function test_employee_history_shows_late_minutes_that_are_already_counted_after_the_tolerance(): void
    {
        // late_minutes dihitung dari jam mulai + toleransi (30 menit), jadi 20 menit berarti terlambat; tidak boleh
        // diberi keterangan "masih toleransi".
        $this->attendance('Andi', '2026-12-16', ['late_minutes' => 20]);
        $this->attendance('Andi', '2026-12-15');

        $this->actingAs($this->employees['Andi']->user)->get(route('employee.attendance.history', ['start_date' => '2026-12-01', 'end_date' => '2026-12-31']))
            ->assertOk()->assertSee('Telat 20m')->assertSee('Tepat waktu')->assertDontSee('toleransi', false);
    }

    public function test_hrd_menu_lists_employee_schedules_and_the_map_notes_attendance_without_coordinates(): void
    {
        $this->attendance('Andi', '2026-12-16'); // tanpa koordinat, seperti data hasil impor fingerprint

        $this->actingAs($this->hrd)->get(route('hrd.dashboard'))->assertOk()->assertSee('Jadwal Karyawan');
        $this->actingAs($this->hrd)->get(route('hrd.attendances.map', ['date' => '2026-12-16']))
            ->assertOk()->assertSee('0 titik dari 1 absensi')->assertSee('1 absensi tidak punya titik lokasi');
    }

    private function user(RoleName $role): User
    {
        $record = Role::query()->firstOrCreate(['name' => $role->value], ['uuid' => (string) Str::uuid()]);

        return User::factory()->create(['role_id' => $record->id, 'uuid' => (string) Str::uuid()]);
    }

    private function attendance(string $name, string $date, array $overrides = []): Attendance
    {
        $status = $overrides['status'] ?? 'present';
        unset($overrides['status']);

        return Attendance::query()->create(array_merge(['uuid' => (string) Str::uuid(), 'employee_id' => $this->employees[$name]->id, 'attendance_date' => $date,
            'shift_id' => $this->shift->id, 'work_location_id' => $this->location->id,
            'check_in_at' => $date.' 08:00:00', 'check_out_at' => $date.' 17:00:00', 'late_minutes' => 0,
            'status_id' => Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', $status)->value('id')], $overrides));
    }

    /** @return array<string, string> nama => kode status, sesuai urutan tampil */
    private function states($response): array
    {
        return $response->viewData('items')->getCollection()->mapWithKeys(fn (array $row): array => [$row['employee']->full_name => $row['state']])->all();
    }
}
