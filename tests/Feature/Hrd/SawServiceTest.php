<?php

namespace Tests\Feature\Hrd;

use App\Enums\RoleName;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\Reference;
use App\Models\Role;
use App\Models\SawCriterion;
use App\Models\SawResult;
use App\Models\SawRun;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\Hrd\SawService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Metrik, penyimpanan, dan halaman SAW. Periode uji: November 2026 (Senin 2 November sampai Senin 30 November;
 * 21 hari kerja Senin-Jumat). Kriteria bawaan sejak versi 0.0.7: K1-K5 (kedisiplinan dari aturan kerja perusahaan);
 * kriteria lama C1-C5 tetap ada dalam keadaan tidak aktif dan dipakai lagi lewat useLegacyCriteria().
 */
class SawServiceTest extends TestCase
{
    use RefreshDatabase;

    private Shift $shift;

    private WorkLocation $location;

    private Role $employeeRole;

    private SawService $saw;

    protected function setUp(): void
    {
        // Migrasi lama memakai fitur khusus MySQL/PostgreSQL (regexp_replace, information_schema),
        // jadi tes ini tidak dapat memakai SQLite bawaan phpunit.xml. RefreshDatabase menghapus semua
        // tabel: jalankan HANYA pada database uji terpisah, bukan database pengembangan, mis.
        // DB_CONNECTION=mysql DB_DATABASE=nama_database_uji php vendor/bin/phpunit tests/Feature/Hrd
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah; lihat catatan di setUp().');
        }

        parent::setUp();

        Carbon::setTestNow('2026-12-06 10:00:00');
        $this->employeeRole = Role::query()->firstOrCreate(['name' => RoleName::Employee->value], ['uuid' => (string) Str::uuid()]);
        $this->location = WorkLocation::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Kantor Uji', 'latitude' => -6.2, 'longitude' => 106.816666, 'radius_meter' => 100]);
        $this->shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift 08-17', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'applicable_days' => 'weekday']);
        $this->saw = app(SawService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_default_criteria_are_the_five_discipline_criteria_with_point_weights(): void
    {
        $active = SawCriterion::query()->with('scales')->where('is_active', true)->orderBy('sort_order')->get();
        $legacy = SawCriterion::query()->where('is_active', false)->orderBy('sort_order')->get();

        $this->assertSame(['K1', 'K2', 'K3', 'K4', 'K5'], $active->pluck('code')->all());
        $this->assertSame([30.0, 25.0, 20.0, 15.0, 10.0], $active->map(fn (SawCriterion $criterion): float => (float) $criterion->weight)->all());
        $this->assertSame(['absent_days', 'late_day_rate', 'late_minutes_avg', 'work_debt_hours', 'incomplete_days'], $active->pluck('metric_key')->all());
        $this->assertTrue($active->every(fn (SawCriterion $criterion): bool => $criterion->type === 'cost' && $criterion->rating_best_high && ! $criterion->is_bonus));
        // Rating 5 = terbaik dengan batas bawah 0; batas naik tegas ke rating 1.
        $this->assertSame([0.0, 1.0, 4.5, 9.0, 18.0], $active->firstWhere('code', 'K4')->scales->sortByDesc('rating')->map(fn ($scale): float => (float) $scale->min_value)->values()->all());
        $this->assertSame([0.0, 10.0, 25.0, 50.0, 75.0], $active->firstWhere('code', 'K2')->scales->sortByDesc('rating')->map(fn ($scale): float => (float) $scale->min_value)->values()->all());

        // Kriteria lama tidak dihapus: bobotnya diubah menjadi poin dan dinonaktifkan.
        $this->assertSame(['C1', 'C2', 'C3', 'C4', 'C5'], $legacy->pluck('code')->all());
        $this->assertEqualsWithDelta(35.29, (float) $legacy->firstWhere('code', 'C1')->weight, 1e-9);
        $this->assertEqualsWithDelta(100.0, $legacy->where('is_bonus', false)->sum('weight'), 1e-9);
        $this->assertTrue((bool) $legacy->firstWhere('code', 'C5')->is_bonus);
    }

    public function test_discipline_metrics_follow_the_company_rules(): void
    {
        $ramadan = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift Ramadan', 'start_time' => '08:00:00', 'end_time' => '16:30:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'applicable_days' => 'weekday']);
        $employee = $this->makeEmployee('E-001');
        EmployeeSchedule::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'shift_id' => $ramadan->id, 'schedule_date' => '2026-11-13', 'is_day_off' => false]);

        $this->attendance($employee, '2026-11-02', '08:29', '17:29');            // tepat waktu, 540 menit
        $this->attendance($employee, '2026-11-03', '08:30', '17:30');            // tepat di batas: terlambat 0 menit
        $this->attendance($employee, '2026-11-04', '08:45:30', '17:00');         // terlambat 15 menit; 495 menit, hutang 45
        $this->attendance($employee, '2026-11-05', '08:00', null);               // tidak lengkap
        $this->attendance($employee, '2026-11-06', '10:00', '12:00', ['mode' => 'wfh']);          // WFH dinilai seperti hari kantor: terlambat 90 menit; 120 menit, hutang 420
        $this->attendance($employee, '2026-11-09', null, null, ['mode' => 'business_trip']);      // dinas luar tanpa scan
        $this->attendance($employee, '2026-11-10', null, null, ['status' => 'sick']);
        $this->attendance($employee, '2026-11-11', null, null, ['status' => 'leave']);
        $this->attendance($employee, '2026-11-12', '07:50', '18:30');            // 640 menit: jam lebih 100, tidak menutup hutang
        $this->attendance($employee, '2026-11-13', '08:10', '16:40', ['shift_id' => $ramadan->id]); // shift 8,5 jam: 510 menit, tanpa hutang

        $metrics = $this->metricsFor('2026-11-01', '2026-11-30')[$employee->id];

        $this->assertSame(21, $metrics['scheduled_days']);
        $this->assertSame(19, $metrics['required_days']);
        $this->assertSame(8, $metrics['present_days']);
        $this->assertSame(11, $metrics['absent_days']);              // K1
        $this->assertSame(7, $metrics['office_days']);
        $this->assertSame(1, $metrics['offsite_days']);              // hanya dinas luar
        $this->assertSame(7, $metrics['checkin_office_days']);
        $this->assertSame(3, $metrics['late_days']);
        $this->assertEqualsWithDelta(42.86, $metrics['late_day_rate'], 0.001);   // K2: 3 dari 7
        $this->assertEqualsWithDelta(35.0, $metrics['late_minutes_avg'], 0.001); // K3: (0 + 15 + 90) / 3
        $this->assertSame(465, $metrics['work_debt_minutes']);
        $this->assertEqualsWithDelta(7.75, $metrics['work_debt_hours'], 0.001);  // K4
        $this->assertSame(1, $metrics['incomplete_days']);                       // K5
        $this->assertSame(100, $metrics['extra_minutes']);
        $this->assertSame(540 + 540 + 495 + 120 + 640 + 510, $metrics['work_minutes']);
        $this->assertSame(8, $metrics['active_days']);

        $row = $this->saw->calculateMonth(2026, 11)['rows'][$employee->id];
        $this->assertSame(['K1' => 1, 'K2' => 3, 'K3' => 3, 'K4' => 3, 'K5' => 4], $row['ratings']);
        $this->assertEqualsWithDelta(1.0, $row['v'], 1e-9);   // satu-satunya karyawan: r = 1 untuk semua kriteria
    }

    public function test_wfh_without_times_is_incomplete_and_owes_the_whole_shift(): void
    {
        $ramadan = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift Ramadan', 'start_time' => '08:00:00', 'end_time' => '16:30:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'applicable_days' => 'weekday']);
        $employee = $this->makeEmployee('E-001');

        $this->attendance($employee, '2026-11-02', null, null, ['mode' => 'wfh']);                              // shift 9 jam: 540 menit
        $this->attendance($employee, '2026-11-03', null, null, ['mode' => 'wfh', 'shift_id' => $ramadan->id]);  // shift 8,5 jam: 510 menit

        $metrics = $this->metricsFor('2026-11-01', '2026-11-30')[$employee->id];

        $this->assertSame(2, $metrics['present_days']);
        $this->assertSame(2, $metrics['incomplete_days']);
        $this->assertSame(1050, $metrics['work_debt_minutes']);
        $this->assertSame(0, $metrics['work_minutes']);
        $this->assertSame(0, $metrics['late_days']);
    }

    public function test_months_without_any_attendance_data_and_future_days_are_not_assessed(): void
    {
        $employee = $this->makeEmployee('E-001', ['join_date' => '2025-01-01']);
        $this->attendance($employee, '2026-12-01', '08:00', '17:00');
        $this->attendance($employee, '2026-12-04', '08:00', null);    // Jumat lalu: tidak lengkap
        $this->attendance($employee, '2026-12-07', '08:00', null);    // hari ini sudah lewat batas uji (Senin 7 > 6)

        $this->assertSame([], $this->saw->calculateMonth(2026, 10)['rows']);

        $metrics = $this->metricsFor('2026-12-01', '2026-12-31')[$employee->id];
        // 1-6 Desember: Selasa sampai Jumat = 4 hari kerja; tanggal sesudah hari ini tidak dihitung.
        $this->assertSame(4, $metrics['scheduled_days']);
        $this->assertSame(2, $metrics['absent_days']);
        $this->assertSame(1, $metrics['incomplete_days']);
    }

    public function test_semester_value_is_the_mean_of_monthly_values_and_is_stored_with_its_last_month(): void
    {
        $employee = $this->makeEmployee('E-001', ['join_date' => '2025-01-01']);
        $other = $this->makeEmployee('E-002', ['join_date' => '2025-01-01']);
        foreach (['2026-07-01', '2026-08-03', '2026-11-02'] as $date) {
            $this->attendance($employee, $date, '08:00', '17:00');
            $this->attendance($other, $date, '09:15', '17:00');
        }

        $semester = $this->saw->calculateSemester(2026, 2);
        $row = $semester['rows'][$employee->id];

        // Juli, Agustus, November punya data; September dan Oktober tanpa data; Desember belum lewat seluruhnya tetapi tanpa data.
        $this->assertSame(['2026-07', '2026-08', '2026-11'], array_keys($row['monthly_values']));
        $this->assertSame(3, $row['months_counted']);
        $this->assertEqualsWithDelta(array_sum($row['monthly_values']) / 3, $row['v'], 1e-5);
        $this->assertSame(1, $row['rank_no']);
        $this->assertSame(2, $semester['rows'][$other->id]['rank_no']);

        $run = $this->saw->generateSemester(2026, 2);
        $this->assertSame(SawRun::PERIOD_SEMESTER, $run->period_type);
        $this->assertSame(12, $run->month);
        $this->assertSame('2026-07-01', $run->start_date->toDateString());
        $this->assertSame('2026-12-31', $run->end_date->toDateString());

        $hrd = $this->makeUser(RoleName::Hrd);
        $this->actingAs($hrd)->post(route('hrd.saw.ranking.generate'), ['type' => 'semester', 'year' => 2026, 'month' => 8])
            ->assertRedirect(route('hrd.saw.ranking', ['type' => 'semester', 'year' => 2026, 'month' => 12]));
        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'semester', 'year' => 2026, 'month' => 9]))
            ->assertOk()->assertSee('Semester 2 (Juli-Desember) 2026')->assertSee('Karyawan E-001');
    }

    public function test_monthly_metrics_follow_the_agreed_definitions(): void
    {
        Holiday::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Libur Uji', 'holiday_date' => '2026-11-04', 'is_national_holiday' => true]);
        $employee = $this->makeEmployee('E-001');

        $this->attendance($employee, '2026-11-02', '08:35', '17:05', ['late_minutes' => 20]);
        $this->attendance($employee, '2026-11-03', '08:00', '17:45');            // lembur 45 menit
        $this->attendance($employee, '2026-11-05', '08:00', '17:20');            // 20 menit < 30, bukan lembur
        $this->attendance($employee, '2026-11-06', null, null, ['status' => 'sick']);
        $this->attendance($employee, '2026-11-09', null, null, ['status' => 'leave']);
        $this->attendance($employee, '2026-11-10', '08:00', null);               // tidak lengkap
        $this->attendance($employee, '2026-11-12', '08:00', '16:30', ['early_leave_minutes' => 30]);
        $this->attendance($employee, '2026-11-13', '08:00', '02:30', ['check_out_next_day' => true]); // lewat tengah malam, 570 menit
        $this->attendance($employee, '2026-11-14', '09:00', '15:00');            // Sabtu: lembur penuh 360 menit, bukan C1

        $metrics = $this->saw->collectMetrics($this->saw->assessableEmployees(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30')), Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))[$employee->id];

        $this->assertSame(20, $metrics['scheduled_days']);       // 21 hari kerja dikurangi 1 libur
        $this->assertSame(1, $metrics['leave_days']);
        $this->assertSame(1, $metrics['sick_permission_days']);
        $this->assertSame(18, $metrics['required_days']);
        $this->assertSame(6, $metrics['present_days']);
        $this->assertSame(12, $metrics['absent_days']);
        $this->assertEqualsWithDelta(33.33, $metrics['attendance_rate'], 0.001);
        $this->assertSame(50, $metrics['late_early_minutes']);   // 20 terlambat + 30 pulang awal
        $this->assertSame(1, $metrics['incomplete_days']);
        $this->assertSame(975, $metrics['overtime_minutes']);    // 45 + 570 + 360
        $this->assertSame(3, $metrics['overtime_days']);
    }

    public function test_schedule_overrides_and_join_date_change_the_scheduled_days(): void
    {
        $employee = $this->makeEmployee('E-001');
        // Senin 2 November libur khusus karyawan ini; Sabtu 7 November dijadwalkan masuk.
        EmployeeSchedule::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'schedule_date' => '2026-11-02', 'is_day_off' => true]);
        EmployeeSchedule::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'shift_id' => $this->shift->id, 'schedule_date' => '2026-11-07', 'is_day_off' => false]);
        $this->attendance($employee, '2026-11-07', '08:00', '17:00');

        $late = $this->makeEmployee('E-002', ['join_date' => '2026-11-16']);

        $metrics = $this->metricsFor('2026-11-01', '2026-11-30');

        $this->assertSame(21, $metrics[$employee->id]['scheduled_days']); // 21 - 1 day off + 1 Sabtu terjadwal
        $this->assertSame(1, $metrics[$employee->id]['present_days']);
        $this->assertSame(0, $metrics[$employee->id]['overtime_minutes']);   // Sabtu terjadwal bukan lembur
        $this->assertSame(11, $metrics[$late->id]['scheduled_days']);        // 16-30 November: 11 hari kerja
    }

    public function test_custom_applicable_days_define_the_working_days(): void
    {
        $shift = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift Sen-Rab', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'late_tolerance_minutes' => 15, 'is_overnight' => false, 'applicable_days' => 'custom', 'custom_days' => ['monday', 'wednesday']]);
        $employee = $this->makeEmployee('E-001', ['shift_id' => $shift->id]);

        $this->assertSame(9, $this->metricsFor('2026-11-01', '2026-11-30')[$employee->id]['scheduled_days']); // 5 Senin + 4 Rabu
    }

    public function test_overnight_shift_overtime_is_measured_from_the_next_day_end(): void
    {
        $night = Shift::query()->create(['uuid' => (string) Str::uuid(), 'name' => 'Shift Malam', 'start_time' => '20:00:00', 'end_time' => '05:00:00', 'late_tolerance_minutes' => 15, 'is_overnight' => true, 'applicable_days' => 'weekday']);
        $employee = $this->makeEmployee('E-001', ['shift_id' => $night->id]);
        $this->attendance($employee, '2026-11-03', '20:00', '06:00', ['check_out_next_day' => true, 'shift_id' => $night->id]);

        $this->assertSame(60, $this->metricsFor('2026-11-01', '2026-11-30')[$employee->id]['overtime_minutes']);
    }

    public function test_generate_monthly_stores_ranked_results_and_a_criteria_snapshot(): void
    {
        $best = $this->makeEmployee('E-001');
        $worst = $this->makeEmployee('E-002');
        foreach (['2026-11-02', '2026-11-03', '2026-11-05', '2026-11-06'] as $date) {
            $this->attendance($best, $date, '08:00', '17:00');
        }
        $this->attendance($worst, '2026-11-02', '09:30', null, ['late_minutes' => 75]);

        $run = $this->saw->generateMonthly(2026, 11);

        $this->assertSame(SawRun::PERIOD_MONTHLY, $run->period_type);
        $this->assertSame(2, $run->total_employees);
        $this->assertSame(['K1', 'K2', 'K3', 'K4', 'K5'], array_column($run->criteria_snapshot, 'code'));
        $results = SawResult::query()->where('run_id', $run->id)->orderBy('rank_no')->get();
        $this->assertSame($best->id, $results[0]->employee_id);
        $this->assertSame(1, $results[0]->rank_no);
        $this->assertGreaterThan($results[1]->preference_value, $results[0]->preference_value);
        $this->assertSame($worst->id, $results[1]->employee_id);
    }

    public function test_regenerating_replaces_results_and_keeps_the_old_snapshot_until_recalculated(): void
    {
        $employee = $this->makeEmployee('E-001');
        $this->attendance($employee, '2026-11-02', '08:00', '17:00');

        $first = $this->saw->generateMonthly(2026, 11);
        SawCriterion::query()->where('code', 'K1')->update(['weight' => 40]);

        $this->assertEqualsWithDelta(30.0, SawRun::query()->find($first->id)->criteria_snapshot[0]['weight'], 1e-9);

        $second = $this->saw->generateMonthly(2026, 11);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, SawResult::query()->where('run_id', $first->id)->count());
        $this->assertEqualsWithDelta(40.0, SawRun::query()->find($first->id)->criteria_snapshot[0]['weight'], 1e-9);
    }

    public function test_annual_value_is_the_mean_of_monthly_values(): void
    {
        $employee = $this->makeEmployee('E-001', ['join_date' => '2025-01-01']);
        $other = $this->makeEmployee('E-002', ['join_date' => '2025-01-01']);
        // Bulan A (Oktober 2026): keduanya hadir penuh pada hari yang ada datanya. Bulan B (November 2026): E-002 sering terlambat.
        foreach (['2026-10-01', '2026-10-02'] as $date) {
            $this->attendance($employee, $date, '08:00', '17:00');
            $this->attendance($other, $date, '08:00', '17:00');
        }
        foreach (['2026-11-02', '2026-11-03'] as $date) {
            $this->attendance($employee, $date, '08:00', '17:00');
            $this->attendance($other, $date, '10:00', '17:00', ['late_minutes' => 105]);
        }

        $annual = $this->saw->calculateAnnual(2026, 11);
        $october = $this->saw->calculateMonth(2026, 10)['rows'][$employee->id]['v'];
        $november = $this->saw->calculateMonth(2026, 11)['rows'][$employee->id]['v'];
        $row = $annual['rows'][$employee->id];

        // Bulan tanpa data absensi sama sekali tidak dinilai: hanya Oktober dan November yang dirata-rata.
        $this->assertSame(2, $row['months_counted']);
        $this->assertCount(2, $row['monthly_values']);
        $this->assertEqualsWithDelta($october, $row['monthly_values']['2026-10'], 1e-9);
        $this->assertEqualsWithDelta($november, $row['monthly_values']['2026-11'], 1e-9);
        $this->assertEqualsWithDelta(($october + $november) / 2, $row['v'], 1e-5);
        $this->assertSame(1, $row['rank_no']);
        $this->assertSame(2, $annual['rows'][$other->id]['rank_no']);
        $this->assertGreaterThan($annual['rows'][$other->id]['v'], $row['v']);
        $this->assertSame(12, $annual['months']);

        $run = $this->saw->generateAnnual(2026, 11);
        $this->assertSame(SawRun::PERIOD_ANNUAL, $run->period_type);
        $this->assertSame(12, $run->months_in_period);
        $this->assertSame('2025-12-01', $run->start_date->toDateString());
        $this->assertSame('2026-11-30', $run->end_date->toDateString());
    }

    public function test_hrd_can_generate_view_and_export_but_employees_cannot(): void
    {
        $employee = $this->makeEmployee('E-001');
        $this->attendance($employee, '2026-11-02', '08:00', '17:00');
        $hrd = $this->makeUser(RoleName::Hrd);

        $this->actingAs($hrd)->post(route('hrd.saw.ranking.generate'), ['type' => 'monthly', 'year' => 2026, 'month' => 11])
            ->assertRedirect(route('hrd.saw.ranking', ['type' => 'monthly', 'year' => 2026, 'month' => 11]))
            ->assertSessionHas('success');
        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'monthly', 'year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('E-001')->assertSee('Karyawan E-001');
        $csv = $this->actingAs($hrd)->get(route('hrd.saw.ranking.export', ['type' => 'monthly', 'year' => 2026, 'month' => 11]));
        $csv->assertOk();
        $this->assertStringContainsString('Nilai Preferensi V', $csv->streamedContent());

        $this->actingAs($this->makeUser(RoleName::Employee))->get(route('hrd.saw.ranking'))->assertForbidden();
    }

    public function test_pages_render_for_the_empty_state_the_criteria_form_and_an_annual_run(): void
    {
        $employee = $this->makeEmployee('E-001', ['join_date' => '2025-01-01']);
        $this->attendance($employee, '2026-11-02', '08:00', '17:45');
        $hrd = $this->makeUser(RoleName::Hrd);

        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'annual', 'year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('belum dihitung')->assertSee('Peringkat Kedisiplinan (SAW)')->assertSee('Kriteria dan Bobot SAW')->assertSee('Impor Absensi Fingerprint');
        $this->actingAs($hrd)->get(route('hrd.saw.criteria'))
            ->assertOk()->assertSee('Ketidakhadiran tanpa keterangan')->assertSee('Arsip kriteria lama')->assertSee('Lembur')
            ->assertSee('weights[K1]', false)->assertSee('scales[K5][5]', false)->assertSee('4 hari atau lebih')->assertDontSee('weights[C1]', false);

        $this->saw->generateAnnual(2026, 11);

        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'annual', 'year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('Karyawan E-001')->assertSee('K1')->assertSee('Ketidakhadiran tanpa keterangan')->assertSee('Hari kerja')->assertDontSee('C5 Lembur');
        $csv = $this->actingAs($hrd)->get(route('hrd.saw.ranking.export', ['type' => 'annual', 'year' => 2026, 'month' => 11]));
        $csv->assertOk();
        $this->assertStringContainsString('Karyawan E-001', $csv->streamedContent());
        $this->actingAs($hrd)->get(route('hrd.saw.ranking.export', ['type' => 'monthly', 'year' => 2026, 'month' => 3]))->assertRedirect();
    }

    public function test_dashboard_card_skips_a_newer_monthly_run_that_has_no_results(): void
    {
        $employee = $this->makeEmployee('E-001', ['join_date' => '2025-01-01']);
        $this->attendance($employee, '2026-11-02', '08:00', '17:00');
        $this->saw->generateMonthly(2026, 11);
        $empty = $this->saw->generateMonthly(2026, 12);   // bulan berjalan tanpa data absensi
        $this->assertSame(0, $empty->total_employees);

        $this->actingAs($this->makeUser(RoleName::Hrd))->get(route('hrd.dashboard'))
            ->assertOk()->assertSee('(November 2026)')->assertSee('Karyawan E-001')->assertDontSee('(Desember 2026)');
    }

    public function test_generating_a_future_period_is_rejected(): void
    {
        $hrd = $this->makeUser(RoleName::Hrd);

        $this->actingAs($hrd)->post(route('hrd.saw.ranking.generate'), ['type' => 'monthly', 'year' => 2026, 'month' => 12])
            ->assertSessionHasNoErrors();
        $this->actingAs($hrd)->post(route('hrd.saw.ranking.generate'), ['type' => 'monthly', 'year' => 2027, 'month' => 1])
            ->assertSessionHasErrors('year');

        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->actingAs($hrd)->post(route('hrd.saw.ranking.generate'), ['type' => 'monthly', 'year' => 2026, 'month' => 7])
            ->assertSessionHasErrors('month');
        $this->assertSame(0, SawRun::query()->where('year', 2026)->where('month', 7)->count());
    }

    public function test_criteria_update_requires_whole_points_and_scales_rising_from_the_best_rating(): void
    {
        $hrd = $this->makeUser(RoleName::Hrd);
        $valid = $this->criteriaPayload();

        $badWeight = $valid;
        $badWeight['weights']['K1'] = 30.5;
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $badWeight)->assertSessionHasErrors('weights.K1');

        // K2: rating 5 = 0, 4 = 10, 3 = 25, ... ; rating 3 tidak boleh di bawah rating 4.
        $badScale = $valid;
        $badScale['scales']['K2'][3] = 5;
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $badScale)->assertSessionHasErrors('scales.K2');

        $badBest = $valid;
        $badBest['scales']['K3'][5] = 1;
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $badBest)->assertSessionHasErrors('scales.K3');

        $this->assertEqualsWithDelta(30.0, (float) SawCriterion::query()->where('code', 'K1')->value('weight'), 1e-9);

        // Jumlah poin tidak harus 100; kriteria lama yang tidak aktif boleh tetap berbobot pecahan.
        $good = $valid;
        $good['weights']['K1'] = 40;
        $good['scales']['K4'] = [5 => 0, 4 => 2, 3 => 4.5, 2 => 9, 1 => 18];
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $good)->assertRedirect(route('hrd.saw.criteria'))->assertSessionHas('success');
        $this->assertEqualsWithDelta(40.0, (float) SawCriterion::query()->where('code', 'K1')->value('weight'), 1e-9);
        $this->assertEqualsWithDelta(2.0, (float) SawCriterion::query()->where('code', 'K4')->first()->scales()->where('rating', 4)->value('min_value'), 1e-9);
        $this->assertFalse((bool) SawCriterion::query()->where('code', 'C1')->value('is_active'));
        $this->assertEqualsWithDelta(35.29, (float) SawCriterion::query()->where('code', 'C1')->value('weight'), 1e-9);
    }

    public function test_bonus_weight_is_ignored_and_at_least_one_scoring_criterion_is_required(): void
    {
        $this->useLegacyCriteria();
        $hrd = $this->makeUser(RoleName::Hrd);

        // Bobot kriteria bonus tidak dihitung dan boleh tidak dikirim (kolom nonaktif di formulir).
        $withoutBonusWeight = $this->criteriaPayload();
        $withoutBonusWeight['weights']['C1'] = 40;
        $withoutBonusWeight['weights']['C2'] = 25;
        $withoutBonusWeight['weights']['C3'] = 25;
        $withoutBonusWeight['weights']['C4'] = 10;
        unset($withoutBonusWeight['weights']['C5']);
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $withoutBonusWeight)->assertSessionHasNoErrors();

        // Semua kriteria bonus: tidak ada yang masuk skor.
        $allBonus = $this->criteriaPayload();
        foreach (array_keys($allBonus['weights']) as $code) {
            $allBonus['bonus'][$code] = 1;
        }
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $allBonus)->assertSessionHasErrors('active');

        // Lembur dikembalikan sebagai kriteria berbobot: poin wajib diisi.
        $scored = $this->criteriaPayload();
        unset($scored['bonus']['C5']);
        $scored['weights'] = ['C1' => 30, 'C2' => 25, 'C3' => 20, 'C4' => 10];
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $scored)->assertSessionHasErrors('weights.C5');
        $scored['weights']['C5'] = 15;
        $this->actingAs($hrd)->put(route('hrd.saw.criteria.update'), $scored)->assertSessionHasNoErrors();
        $this->assertFalse((bool) SawCriterion::query()->where('code', 'C5')->value('is_bonus'));
        $this->assertEqualsWithDelta(15.0, (float) SawCriterion::query()->where('code', 'C5')->value('weight'), 1e-9);
    }

    public function test_overtime_bonus_is_rated_and_shown_but_does_not_change_v_or_rank(): void
    {
        $this->useLegacyCriteria();
        $plain = $this->makeEmployee('E-001');
        $overtime = $this->makeEmployee('E-002');
        foreach (['2026-11-02', '2026-11-03', '2026-11-05'] as $date) {
            $this->attendance($plain, $date, '08:00', '17:00');
            $this->attendance($overtime, $date, '08:00', '17:00');
        }
        $this->attendance($overtime, '2026-11-14', '09:00', '15:00'); // Sabtu: lembur penuh 360 menit

        $month = $this->saw->calculateMonth(2026, 11);
        $first = $month['rows'][$plain->id];
        $second = $month['rows'][$overtime->id];

        $this->assertSame(360, $second['metrics']['overtime_minutes']);
        $this->assertSame(0, $first['metrics']['overtime_minutes']);
        $this->assertGreaterThan($first['ratings']['C5'], $second['ratings']['C5']);
        $this->assertEqualsWithDelta($first['v'], $second['v'], 1e-9);
        $this->assertSame($first['rank_no'], $second['rank_no']);
        $this->assertArrayNotHasKey('C5', $second['normalized']);
        $this->assertSame([true], array_values(array_unique(array_column(array_filter($month['criteria'], fn (array $criterion): bool => $criterion['code'] === 'C5'), 'is_bonus'))));

        $run = $this->saw->generateMonthly(2026, 11);
        $headers = $this->saw->exportHeaders($run);
        $valueIndex = array_search('Nilai Preferensi V', $headers, true);
        $this->assertNotFalse($valueIndex);
        $this->assertStringStartsWith('Bonus C5 Lembur', $headers[$valueIndex + 1]);
        // Setelah V: 2 kolom bonus, lalu jam lebih, dinas/tugas luar, cuti, sakit/izin, dan bulan dinilai.
        $this->assertCount($valueIndex + 8, $headers);
        $this->assertCount(count($headers), $this->saw->exportRows($run)[0]);

        $hrd = $this->makeUser(RoleName::Hrd);
        $this->actingAs($hrd)->get(route('hrd.saw.ranking', ['type' => 'monthly', 'year' => 2026, 'month' => 11]))
            ->assertOk()->assertSee('tidak masuk peringkat');
    }

    /**
     * Pakai lagi kriteria lama C1-C5 (bobot poin 35,29/29,41/23,53/11,77, lembur bonus) dan nonaktifkan K1-K5.
     */
    private function useLegacyCriteria(): void
    {
        SawCriterion::query()->where('code', 'like', 'K%')->update(['is_active' => false]);
        SawCriterion::query()->where('code', 'like', 'C%')->update(['is_active' => true]);
    }

    /** @return array<string, array<string, mixed>> */
    private function criteriaPayload(): array
    {
        $payload = ['weights' => [], 'scales' => [], 'active' => [], 'bonus' => []];
        foreach (SawCriterion::query()->with('scales')->get() as $criterion) {
            $payload['weights'][$criterion->code] = (float) $criterion->weight;
            if ($criterion->is_active) {
                $payload['active'][$criterion->code] = 1;
            }
            if ($criterion->is_bonus) {
                $payload['bonus'][$criterion->code] = 1;
            }
            foreach ($criterion->scales as $scale) {
                $payload['scales'][$criterion->code][$scale->rating] = (float) $scale->min_value;
            }
        }

        return $payload;
    }

    /** @return array<int, array<string, mixed>> */
    private function metricsFor(string $start, string $end): array
    {
        $startDate = Carbon::parse($start);
        $endDate = Carbon::parse($end);

        return $this->saw->collectMetrics($this->saw->assessableEmployees($startDate, $endDate), $startDate, $endDate);
    }

    private function makeUser(RoleName $role): User
    {
        $roleModel = Role::query()->firstOrCreate(['name' => $role->value], ['uuid' => (string) Str::uuid()]);

        return User::factory()->create(['role_id' => $roleModel->id, 'uuid' => (string) Str::uuid()]);
    }

    private function makeEmployee(string $number, array $attributes = []): Employee
    {
        $user = $this->makeUser(RoleName::Employee);

        return Employee::query()->create(array_merge([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'employee_number' => $number,
            'full_name' => 'Karyawan '.$number,
            'work_location_id' => $this->location->id,
            'shift_id' => $this->shift->id,
            'join_date' => '2026-01-01',
            'is_active' => true,
        ], $attributes));
    }

    /**
     * @param  array{status?: string, late_minutes?: int, early_leave_minutes?: int, check_out_next_day?: bool, shift_id?: int, mode?: string}  $options
     */
    private function attendance(Employee $employee, string $date, ?string $checkIn, ?string $checkOut, array $options = []): Attendance
    {
        $status = $options['status'] ?? ((int) ($options['late_minutes'] ?? 0) > 0 ? 'late' : 'present');
        $checkOutDate = ! empty($options['check_out_next_day']) ? Carbon::parse($date)->addDay()->toDateString() : $date;

        return Attendance::query()->create([
            'uuid' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'shift_id' => $options['shift_id'] ?? $this->shift->id,
            'work_location_id' => $this->location->id,
            'attendance_date' => $date,
            'check_in_at' => $checkIn === null ? null : $date.' '.$checkIn.(strlen($checkIn) === 5 ? ':00' : ''),
            'check_out_at' => $checkOut === null ? null : $checkOutDate.' '.$checkOut.':00',
            'check_in_work_mode_id' => isset($options['mode']) ? Reference::query()->where('group_id', 'WORK_MODE')->where('description', $options['mode'])->value('id') : null,
            'late_minutes' => $options['late_minutes'] ?? 0,
            'early_leave_minutes' => $options['early_leave_minutes'] ?? 0,
            'status_id' => Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', $status)->value('id'),
        ]);
    }
}
