<?php

namespace Tests\Feature\Demo;

use App\Enums\RoleName;
use App\Http\Middleware\BlockForDemoUsers;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\Attendance;
use App\Models\AttendanceLog;
use App\Models\AttendanceMonthlySummary;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\Reference;
use App\Models\Role;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\Demo\DemoDataService;
use App\Services\Hrd\HrdService;
use App\Services\Hrd\LeaveBalanceService;
use App\Services\Hrd\SawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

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
        Storage::fake('public');
        $this->location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_meter' => 100]);
        $this->shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift 08-17', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- pembatas HRD demo ----

    public function test_demo_hrd_is_blocked_from_import_criteria_leave_balance_and_schedule_changes(): void
    {
        $demoHrd = $this->user(RoleName::Hrd, true);

        $this->actingAs($demoHrd)->get(route('hrd.attendance-imports'))
            ->assertRedirect(route('hrd.dashboard'))->assertSessionHas('error', BlockForDemoUsers::MESSAGE);

        foreach ([
            ['post', route('hrd.attendance-imports.store')],
            ['put', route('hrd.saw.criteria.update')],
            ['post', route('hrd.leave-balances.generate')],
            ['post', route('hrd.leave-balances.adjust', 1)],
            ['post', route('hrd.employee-schedules.store')],
            ['delete', route('hrd.employee-schedules.destroy', 1)],
        ] as [$method, $url]) {
            $this->actingAs($demoHrd)->{$method}($url)->assertRedirect()->assertSessionHas('error', BlockForDemoUsers::MESSAGE);
        }
    }

    public function test_regular_hrd_keeps_access_to_import_and_other_features(): void
    {
        $hrd = $this->user(RoleName::Hrd);

        $this->actingAs($hrd)->get(route('hrd.attendance-imports'))->assertOk();
        $this->actingAs($hrd)->get(route('hrd.saw.criteria'))->assertOk();
    }

    public function test_demo_hrd_can_still_open_dashboard_attendance_ranking_and_criteria_pages(): void
    {
        $demoHrd = $this->user(RoleName::Hrd, true);

        foreach (['hrd.dashboard', 'hrd.attendances', 'hrd.saw.ranking', 'hrd.saw.criteria', 'hrd.leave-requests'] as $name) {
            $this->actingAs($demoHrd)->get(route($name))->assertOk();
        }
    }

    public function test_import_menu_is_hidden_from_demo_hrd_only(): void
    {
        $this->actingAs($this->user(RoleName::Hrd, true))->get(route('hrd.dashboard'))->assertOk()->assertDontSee('Impor Absensi Fingerprint');
        $this->actingAs($this->user(RoleName::Hrd))->get(route('hrd.dashboard'))->assertOk()->assertSee('Impor Absensi Fingerprint');
    }

    // ---- absen demo yang aman ----

    public function test_demo_check_in_stores_no_real_location_photo_ip_or_device(): void
    {
        $user = $this->user(RoleName::Employee, true);
        $employee = $this->employee($user, 'Demo 01');

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'TestAgent/1.0'])
            ->post(route('employee.attendance.check-in.store'), $this->checkPayload(-6.9, 107.6, ['gps_accuracy_meter' => 12, 'note' => 'dari Bandung']))
            ->assertRedirect(route('employee.attendance'))->assertSessionHas('success');

        $attendance = Attendance::query()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta(-6.2, (float) $attendance->check_in_latitude, 0.0001);
        $this->assertEqualsWithDelta(106.8, (float) $attendance->check_in_longitude, 0.0001);
        $this->assertTrue((bool) $attendance->check_in_is_inside_radius);
        $this->assertFalse((bool) $attendance->is_need_approval);
        $this->assertNull($attendance->check_in_note);
        $this->assertNull($attendance->check_in_device_info);

        $log = AttendanceLog::query()->where('attendance_id', $attendance->id)->firstOrFail();
        $this->assertNull($log->ip_address);
        $this->assertNull($log->user_agent);
        $this->assertNull($log->device_info);
        $this->assertEqualsWithDelta(-6.2, (float) $log->latitude, 0.0001);

        $this->assertNull(ActivityLog::query()->where('user_id', $user->id)->where('action', 'check_in')->firstOrFail()->ip_address);

        $this->assertSame([], Storage::disk('public')->allFiles('attendance'));
        $this->assertSame(config('demo.placeholder_photo_path'), Attachment::query()->findOrFail($attendance->check_in_photo_attachment_id)->path);
    }

    public function test_regular_employee_check_in_still_stores_real_location_photo_and_ip(): void
    {
        $user = $this->user(RoleName::Employee);
        $employee = $this->employee($user, 'Karyawan Biasa');
        $workMode = Reference::query()->where('group_id', 'WORK_MODE')->where('description', '!=', 'office')->firstOrFail();

        $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'TestAgent/1.0'])
            ->post(route('employee.attendance.check-in.store'), $this->checkPayload(-6.9, 107.6, ['work_mode_id' => $workMode->id, 'note' => 'dari Bandung']))
            ->assertRedirect(route('employee.attendance'))->assertSessionHas('success');

        $attendance = Attendance::query()->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEqualsWithDelta(-6.9, (float) $attendance->check_in_latitude, 0.0001);
        $this->assertFalse((bool) $attendance->check_in_is_inside_radius);
        $this->assertTrue((bool) $attendance->is_need_approval);
        $this->assertSame('dari Bandung', $attendance->check_in_note);
        $this->assertSame('203.0.113.9', AttendanceLog::query()->where('attendance_id', $attendance->id)->value('ip_address'));
        $this->assertCount(1, Storage::disk('public')->allFiles('attendance'));
    }

    public function test_demo_employee_can_reset_today_and_check_in_again(): void
    {
        $user = $this->user(RoleName::Employee, true);
        $employee = $this->employee($user, 'Demo 02');

        $this->actingAs($user)->post(route('employee.attendance.check-in.store'), $this->checkPayload(-6.2, 106.8))->assertSessionHas('success');
        $this->actingAs($user)->post(route('employee.attendance.check-out.store'), $this->checkPayload(-6.2, 106.8))->assertSessionHas('success');
        $this->assertNotNull(Attendance::query()->where('employee_id', $employee->id)->value('check_out_at'));

        $this->actingAs($user)->post(route('employee.attendance.demo-reset'))->assertRedirect(route('employee.attendance'))->assertSessionHas('success');
        $this->assertSame(0, Attendance::query()->where('employee_id', $employee->id)->count());
        $this->assertSame(0, AttendanceLog::query()->where('employee_id', $employee->id)->count());

        $this->actingAs($user)->post(route('employee.attendance.check-in.store'), $this->checkPayload(-6.2, 106.8))->assertSessionHas('success');
        $this->assertSame(1, Attendance::query()->where('employee_id', $employee->id)->count());
    }

    public function test_regular_employee_cannot_use_demo_reset(): void
    {
        $user = $this->user(RoleName::Employee);
        $this->employee($user, 'Karyawan Biasa');

        $this->actingAs($user)->post(route('employee.attendance.demo-reset'))->assertForbidden();
    }

    public function test_reset_only_removes_todays_attendance_of_the_logged_in_demo_employee(): void
    {
        $user = $this->user(RoleName::Employee, true);
        $employee = $this->employee($user, 'Demo 03');
        $other = $this->employee($this->user(RoleName::Employee, true), 'Demo 04');
        $today = $this->attendance($employee, '2026-12-17');
        $yesterday = $this->attendance($employee, '2026-12-16');
        $othersToday = $this->attendance($other, '2026-12-17');

        $this->actingAs($user)->post(route('employee.attendance.demo-reset'))->assertRedirect();

        $this->assertNull(Attendance::query()->find($today->id));
        $this->assertNotNull(Attendance::query()->find($yesterday->id));
        $this->assertNotNull(Attendance::query()->find($othersToday->id));
    }

    // ---- demo dikecualikan dari analisis ----

    public function test_saw_assessable_employees_exclude_demo_employees(): void
    {
        $real = $this->employee($this->user(RoleName::Employee), 'Karyawan A');
        $demo = $this->employee($this->user(RoleName::Employee, true), 'Demo 05');

        $ids = app(SawService::class)->assessableEmployees(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'))->pluck('id')->all();

        $this->assertContains($real->id, $ids);
        $this->assertNotContains($demo->id, $ids);
    }

    public function test_monthly_summary_and_leave_balance_skip_demo_employees(): void
    {
        $real = $this->employee($this->user(RoleName::Employee), 'Karyawan A');
        $demo = $this->employee($this->user(RoleName::Employee, true), 'Demo 06');
        $this->attendance($real, '2026-12-10');
        $this->attendance($demo, '2026-12-10');
        $this->actingAs($this->user(RoleName::Hrd));

        app(HrdService::class)->generateMonthlyReport(['year' => 2026, 'month' => 12]);
        app(LeaveBalanceService::class)->sync(2026);

        $this->assertSame(1, AttendanceMonthlySummary::query()->where('employee_id', $real->id)->count());
        $this->assertSame(0, AttendanceMonthlySummary::query()->where('employee_id', $demo->id)->count());
        $this->assertSame(1, LeaveBalance::query()->where('employee_id', $real->id)->count());
        $this->assertSame(0, LeaveBalance::query()->where('employee_id', $demo->id)->count());
    }

    public function test_daily_roster_hides_demo_employees_from_regular_hrd_but_shows_them_to_demo_hrd(): void
    {
        $this->employee($this->user(RoleName::Employee), 'Karyawan A');
        $this->employee($this->user(RoleName::Employee, true), 'Demo 07');
        $names = fn ($response): array => collect($response->viewData('items')->items())->map(fn (array $row): string => $row['employee']->full_name)->all();

        $regular = $this->actingAs($this->user(RoleName::Hrd))->get(route('hrd.attendances', ['date' => '2026-12-17']))->assertOk();
        $demoView = $this->actingAs($this->user(RoleName::Hrd, true))->get(route('hrd.attendances', ['date' => '2026-12-17']))->assertOk();

        $this->assertSame(['Karyawan A'], $names($regular));
        $this->assertEqualsCanonicalizing(['Karyawan A', 'Demo 07'], $names($demoView));
    }

    // ---- perintah demo:siapkan dan demo:bersihkan ----

    public function test_siapkan_requires_passwords_and_is_idempotent(): void
    {
        config(['demo.hrd_password' => null, 'demo.employee_password' => null]);
        $this->artisan('demo:siapkan')->assertFailed();
        $this->assertSame(0, User::query()->where('is_demo', true)->count());

        config(['demo.hrd_password' => 'KataSandiHrdDemo1', 'demo.employee_password' => 'KataSandiKaryawan1']);
        $this->artisan('demo:siapkan', ['--karyawan' => 3])->assertSuccessful();
        $this->artisan('demo:siapkan', ['--karyawan' => 3])->assertSuccessful();

        $this->assertSame(4, User::query()->where('is_demo', true)->count());
        $this->assertSame(3, Employee::query()->demoOnly()->count());
        $hrd = User::query()->where('email', config('demo.hrd_email'))->firstOrFail();
        $this->assertTrue(Hash::check('KataSandiHrdDemo1', $hrd->password));
        $this->assertSame(RoleName::Hrd->value, $hrd->roleName());

        $first = Employee::query()->where('employee_number', 'DEMO-01')->with(['department', 'workLocation', 'user'])->firstOrFail();
        $this->assertSame('Demo', $first->department->name);
        $this->assertSame('Lokasi Demo', $first->workLocation->name);
        $this->assertTrue(Hash::check('KataSandiKaryawan1', $first->user->password));
        $this->assertSame(1, WorkLocation::query()->where('name', 'Lokasi Demo')->count());
    }

    public function test_bersihkan_removes_demo_activity_but_keeps_other_data_and_the_accounts(): void
    {
        $demoUser = $this->user(RoleName::Employee, true);
        $demo = $this->employee($demoUser, 'Demo 08');
        $real = $this->employee($this->user(RoleName::Employee), 'Karyawan A');
        $this->attendance($demo, '2026-12-10');
        $this->attendance($real, '2026-12-10');
        DB::table('sessions')->insert(['id' => 'sesi-demo', 'user_id' => $demoUser->id, 'ip_address' => '203.0.113.9', 'user_agent' => 'x', 'payload' => 'x', 'last_activity' => time()]);

        $counts = app(DemoDataService::class)->purge();

        $this->assertSame(1, $counts['absensi']);
        $this->assertSame(0, Attendance::query()->where('employee_id', $demo->id)->count());
        $this->assertSame(1, Attendance::query()->where('employee_id', $real->id)->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $demoUser->id)->count());
        $this->assertNotNull(User::query()->find($demoUser->id));
        $this->assertNotNull(Employee::query()->find($demo->id));
    }

    // ---- tampilan ----

    public function test_login_page_shows_the_demo_card_only_when_enabled_and_hides_passwords_on_request(): void
    {
        config(['demo.enabled' => false]);
        $this->get(route('login'))->assertOk()->assertDontSee('Coba demo');

        config(['demo.enabled' => true, 'demo.show_credentials' => true, 'demo.hrd_password' => 'KataSandiHrdDemo1', 'demo.employee_password' => 'KataSandiKaryawan1']);
        $this->get(route('login'))->assertOk()->assertSee('Coba demo')->assertSee('hrd-demo@demo.toktok')->assertSee('KataSandiHrdDemo1')->assertSee('demo-20@demo.toktok');

        config(['demo.show_credentials' => false]);
        $this->get(route('login'))->assertOk()->assertSee('Coba demo')->assertDontSee('KataSandiHrdDemo1')->assertDontSee('KataSandiKaryawan1');
    }

    public function test_demo_banner_is_shown_only_to_demo_accounts(): void
    {
        $demoUser = $this->user(RoleName::Employee, true);
        $this->employee($demoUser, 'Demo 09');
        $regularUser = $this->user(RoleName::Employee);
        $this->employee($regularUser, 'Karyawan A');

        $this->actingAs($demoUser)->get(route('employee.dashboard'))->assertOk()->assertSee('Akun demo.');
        $this->actingAs($regularUser)->get(route('employee.dashboard'))->assertOk()->assertDontSee('Akun demo.');
    }

    // ---- pembantu ----

    private function user(RoleName $role, bool $demo = false): User
    {
        $record = Role::query()->firstOrCreate(['name' => $role->value], ['uuid' => (string) Str::uuid()]);

        return User::factory()->create(['role_id' => $record->id, 'uuid' => (string) Str::uuid(), 'is_demo' => $demo]);
    }

    private function employee(User $user, string $name): Employee
    {
        return Employee::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'employee_number' => 'T-'.Str::upper(Str::random(6)), 'full_name' => $name,
            'work_location_id' => $this->location->id, 'shift_id' => $this->shift->id, 'join_date' => '2025-01-01', 'is_active' => true]);
    }

    private function attendance(Employee $employee, string $date): Attendance
    {
        return Attendance::query()->create([
            'uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => $date,
            'shift_id' => $this->shift->id, 'work_location_id' => $this->location->id,
            'check_in_at' => $date.' 08:00:00', 'check_out_at' => $date.' 17:00:00', 'late_minutes' => 0,
            'status_id' => (int) Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', 'present')->value('id'),
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function checkPayload(float $latitude, float $longitude, array $extra = []): array
    {
        return array_merge(['photo_data' => 'data:image/jpeg;base64,'.base64_encode('foto-uji'), 'latitude' => $latitude, 'longitude' => $longitude], $extra);
    }
}
