<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Reference;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\Hrd\LeaveBalanceService;
use App\Services\Hrd\MasterDataDefaultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeaveBalanceAndMasterDataTest extends TestCase
{
    use RefreshDatabase;

    private User $hrd;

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

        Carbon::setTestNow('2026-12-17 09:00:00');
        $this->hrd = $this->user(RoleName::Hrd);
        $this->location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);
        $this->shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift 08-17', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_leave_balance_counts_imported_and_app_leave_days_for_employees_without_an_account(): void
    {
        $employee = $this->employee('Andi');
        $this->attendance($employee, '2026-03-02', 'leave', ['source' => 'fingerprint']);
        $this->attendance($employee, '2026-03-03', 'leave');
        $this->attendance($employee, '2026-03-04', 'sick');

        $result = app(LeaveBalanceService::class)->sync(2026);

        $balance = $this->balance($employee);
        $this->assertSame([12, 2, 10], [(int) $balance->total_quota, (int) $balance->used_quota, (int) $balance->remaining_quota]);
        $this->assertSame(1, $result['created']);
        $this->assertSame(2, $result['used_days']);
    }

    public function test_sync_keeps_an_adjusted_total_and_recounts_the_used_days(): void
    {
        $employee = $this->employee('Budi');
        LeaveBalance::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type_id' => $this->referenceId('LEAVE_TYPE', 'annual_leave'),
            'year' => 2026, 'total_quota' => 14, 'used_quota' => 0, 'remaining_quota' => 14]);
        $this->attendance($employee, '2026-03-02', 'leave');

        app(LeaveBalanceService::class)->sync(2026);

        $balance = $this->balance($employee);
        $this->assertSame([14, 1, 13], [(int) $balance->total_quota, (int) $balance->used_quota, (int) $balance->remaining_quota]);
    }

    public function test_monthly_report_filters_by_range_and_includes_employees_without_an_account(): void
    {
        $employee = $this->employee('Citra');
        $this->attendance($employee, '2026-01-05', 'present');
        $this->attendance($employee, '2026-02-10', 'present');

        $this->actingAs($this->hrd)->post(route('hrd.reports.monthly-attendance.generate'), ['start_date' => '2026-01-01', 'end_date' => '2026-02-28'])->assertRedirect();

        $january = $this->actingAs($this->hrd)->get(route('hrd.reports.monthly-attendance', ['start_date' => '2026-01-01', 'end_date' => '2026-01-31']))->assertOk();
        $this->assertSame([1], $january->viewData('items')->getCollection()->pluck('month')->values()->all());

        $both = $this->actingAs($this->hrd)->get(route('hrd.reports.monthly-attendance', ['start_date' => '2026-01-01', 'end_date' => '2026-02-28']))->assertOk();
        $this->assertSame([1, 2], $both->viewData('items')->getCollection()->pluck('month')->values()->all());
    }

    public function test_leave_list_matches_requests_that_overlap_the_selected_dates(): void
    {
        $employee = $this->employee('Dedi');
        $leave = LeaveRequest::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'leave_type_id' => $this->referenceId('LEAVE_TYPE', 'annual_leave'),
            'start_date' => '2026-02-27', 'end_date' => '2026-03-02', 'total_days' => 2, 'reason' => 'uji', 'status_id' => $this->referenceId('APPROVAL_STATUS', 'pending')]);

        $this->assertSame([$leave->id], $this->ids('hrd.leave-requests', ['start_date' => '2026-03-01', 'end_date' => '2026-03-31'], 'items'));
        $this->assertSame([], $this->ids('hrd.leave-requests', ['start_date' => '2026-04-01', 'end_date' => '2026-04-30'], 'items'));
        $this->assertSame([$leave->id], $this->ids('hrd.leave-requests', [], 'items'));
    }

    public function test_correction_list_filters_by_the_selected_dates(): void
    {
        $employee = $this->employee('Eka');
        $correction = AttendanceCorrectionRequest::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id,
            'correction_date' => '2026-05-07', 'reason' => 'uji', 'status_id' => $this->referenceId('APPROVAL_STATUS', 'pending')]);

        $this->assertSame([$correction->id], $this->ids('hrd.attendance-corrections', ['start_date' => '2026-05-01', 'end_date' => '2026-05-31'], 'items'));
        $this->assertSame([], $this->ids('hrd.attendance-corrections', ['start_date' => '2026-06-01', 'end_date' => '2026-06-30'], 'items'));
    }

    public function test_employees_without_department_or_position_get_the_default_values(): void
    {
        $employee = $this->employee('Fajar');

        $this->assertSame(1, app(MasterDataDefaultsService::class)->fillMissing());

        $employee->refresh()->load(['department', 'position']);
        $this->assertSame([MasterDataDefaultsService::DEPARTMENT, MasterDataDefaultsService::POSITION], [$employee->department?->name, $employee->position?->name]);
        $this->assertSame(0, app(MasterDataDefaultsService::class)->fillMissing());
    }

    private function user(RoleName $role): User
    {
        $record = Role::query()->firstOrCreate(['name' => $role->value], ['uuid' => (string) Str::uuid()]);

        return User::factory()->create(['role_id' => $record->id, 'uuid' => (string) Str::uuid()]);
    }

    /** Karyawan tanpa akun pengguna, tanpa departemen dan posisi, seperti hasil impor. */
    private function employee(string $name): Employee
    {
        return Employee::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => null, 'employee_number' => 'E-'.$name, 'full_name' => $name,
            'work_location_id' => $this->location->id, 'shift_id' => $this->shift->id, 'join_date' => '2025-01-01', 'is_active' => true]);
    }

    private function attendance(Employee $employee, string $date, string $status, array $overrides = []): Attendance
    {
        $worked = in_array($status, ['present', 'late'], true);

        return Attendance::query()->create(array_merge([
            'uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => $date,
            'shift_id' => $this->shift->id, 'work_location_id' => $this->location->id,
            'check_in_at' => $worked ? $date.' 08:00:00' : null, 'check_out_at' => $worked ? $date.' 17:00:00' : null,
            'late_minutes' => 0, 'status_id' => $this->referenceId('ATTENDANCE_STATUS', $status),
        ], $overrides));
    }

    private function balance(Employee $employee): LeaveBalance
    {
        return LeaveBalance::query()->where('employee_id', $employee->id)->where('year', 2026)->firstOrFail();
    }

    private function referenceId(string $group, string $description): int
    {
        return (int) Reference::query()->where('group_id', $group)->where('description', $description)->value('id');
    }

    /** @return array<int, int> id baris pada daftar yang ditampilkan */
    private function ids(string $route, array $query, string $key): array
    {
        return $this->actingAs($this->hrd)->get(route($route, $query))->assertOk()->viewData($key)->getCollection()->pluck('id')->values()->all();
    }
}
