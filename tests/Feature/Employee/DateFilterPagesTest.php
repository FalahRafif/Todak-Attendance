<?php

namespace Tests\Feature\Employee;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Employee;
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

class DateFilterPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Employee $employee;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL; RefreshDatabase menghapus semua tabel, jadi jalankan HANYA pada
        // database uji terpisah, mis. DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php artisan test
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();

        Carbon::setTestNow('2026-12-17 09:00:00');
        $role = Role::query()->firstOrCreate(['name' => RoleName::Employee->value], ['uuid' => (string) Str::uuid()]);
        $this->user = User::factory()->create(['role_id' => $role->id, 'uuid' => (string) Str::uuid()]);
        $location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);
        $shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift 08-17', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'is_active' => true]);
        $this->employee = Employee::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $this->user->id, 'employee_number' => 'E-001', 'full_name' => 'Karyawan Uji',
            'work_location_id' => $location->id, 'shift_id' => $shift->id, 'join_date' => '2025-01-01', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_history_defaults_to_this_month_and_accepts_a_range(): void
    {
        $this->attendance('2026-03-10');
        $this->attendance('2026-12-02');

        $this->actingAs($this->user)->get(route('employee.attendance.history'))
            ->assertOk()->assertSee('data-ka-date-range', false)->assertSee('Tahun lalu')
            ->assertSee($this->detailUrl('2026-12-02'), false)->assertDontSee($this->detailUrl('2026-03-10'), false);

        $this->actingAs($this->user)->get(route('employee.attendance.history', ['start_date' => '2026-03-01', 'end_date' => '2026-03-31']))
            ->assertOk()->assertSee($this->detailUrl('2026-03-10'), false)->assertDontSee($this->detailUrl('2026-12-02'), false);
    }

    public function test_history_pagination_uses_bootstrap_markup(): void
    {
        for ($day = 1; $day <= 12; $day++) {
            $this->attendance(sprintf('2026-12-%02d', $day));
        }

        $this->actingAs($this->user)->get(route('employee.attendance.history'))
            ->assertOk()->assertSee('class="page-link"', false)->assertSee('Menampilkan 1–10 dari 12')->assertDontSee('w-5 h-5', false);
    }

    public function test_leave_and_correction_lists_default_to_all_dates_and_filter_by_range(): void
    {
        $pending = Reference::query()->where('group_id', 'APPROVAL_STATUS')->value('id');
        $type = Reference::query()->where('group_id', 'LEAVE_TYPE')->value('id');
        $leave = fn (string $start, string $end) => LeaveRequest::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $this->employee->id,
            'leave_type_id' => $type, 'start_date' => $start, 'end_date' => $end, 'total_days' => 1, 'reason' => 'uji', 'status_id' => $pending]);
        $february = $leave('2026-02-27', '2026-03-02');
        $may = $leave('2026-05-05', '2026-05-05');
        $correction = AttendanceCorrectionRequest::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $this->employee->id,
            'correction_date' => '2026-05-07', 'reason' => 'uji', 'status_id' => $pending]);

        $this->actingAs($this->user)->get(route('employee.leave-requests'))
            ->assertOk()->assertSee(route('employee.leave-requests.show', $february->id), false)->assertSee(route('employee.leave-requests.show', $may->id), false);
        // pengajuan yang mulai sebelum Maret tetapi berakhir di Maret tetap tampil
        $this->actingAs($this->user)->get(route('employee.leave-requests', ['start_date' => '2026-03-01', 'end_date' => '2026-03-31']))
            ->assertOk()->assertSee(route('employee.leave-requests.show', $february->id), false)->assertDontSee(route('employee.leave-requests.show', $may->id), false);

        $this->actingAs($this->user)->get(route('employee.attendance-corrections', ['start_date' => '2026-05-01', 'end_date' => '2026-05-31']))
            ->assertOk()->assertSee(route('employee.attendance-corrections.show', $correction->id), false);
        $this->actingAs($this->user)->get(route('employee.attendance-corrections', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30']))
            ->assertOk()->assertDontSee(route('employee.attendance-corrections.show', $correction->id), false);
    }

    public function test_calendar_loads_the_whole_year_into_the_main_calendar_by_default(): void
    {
        $this->attendance('2026-01-05');
        $this->attendance('2026-11-20');

        $response = $this->actingAs($this->user)->get(route('employee.attendance.calendar'));

        // satu kalender saja (FullCalendar) dengan rentang setahun
        $response->assertOk()->assertSee('id="attendance-calendar"', false)->assertDontSee('ka-year-grid', false)
            ->assertSee("var rangeStart = '2026-01-01';", false)->assertSee("var rangeEnd = '2027-01-01';", false);
        $this->assertCount(2, array_filter($response->viewData('events')->all(), fn (array $event): bool => str_starts_with($event['id'], 'attendance-')));
    }

    private function attendance(string $date): Attendance
    {
        return Attendance::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $this->employee->id, 'attendance_date' => $date,
            'shift_id' => $this->employee->shift_id, 'work_location_id' => $this->employee->work_location_id,
            'check_in_at' => $date.' 08:00:00', 'check_out_at' => $date.' 17:00:00', 'late_minutes' => 0,
            'status_id' => Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', 'present')->value('id')]);
    }

    private function detailUrl(string $date): string
    {
        return route('employee.attendance.history.show', Attendance::query()->whereDate('attendance_date', $date)->value('id'));
    }
}
