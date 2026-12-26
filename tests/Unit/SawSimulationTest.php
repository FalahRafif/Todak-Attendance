<?php

namespace Tests\Unit;

use Carbon\CarbonImmutable;
use Database\Seeders\Simulation\AttendanceSimulator;
use Database\Seeders\Simulation\OfficialHolidays;
use Database\Seeders\Simulation\SeededRandom;
use PHPUnit\Framework\TestCase;

/**
 * Pembangkit data simulasi SAW (30 karyawan x 12 bulan) tanpa database: deterministik, konsisten dengan rumus aplikasi,
 * dan tidak menghasilkan baris yang mustahil. Data ini sintetis, bukan hasil pengukuran.
 */
class SawSimulationTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private static ?array $data = null;

    private function data(): array
    {
        return self::$data ??= (new AttendanceSimulator())->generate();
    }

    public function test_same_seed_gives_same_output_and_different_seed_gives_different_output(): void
    {
        $this->assertSame(md5(json_encode($this->data())), md5(json_encode((new AttendanceSimulator())->generate())));
        $this->assertNotSame(md5(json_encode($this->data())), md5(json_encode((new AttendanceSimulator(1))->generate())));
    }

    public function test_random_streams_are_independent_and_reproducible(): void
    {
        $a = SeededRandom::stream(1, 2, 3);
        $b = SeededRandom::stream(1, 2, 3);
        $c = SeededRandom::stream(1, 2, 4);

        $this->assertSame([$a->float(), $a->float(), $a->float()], [$b->float(), $b->float(), $b->float()]);
        $this->assertNotSame(SeededRandom::stream(1, 2, 3)->float(), $c->float());
        for ($i = 0; $i < 200; $i++) {
            $value = $a->float();
            $this->assertGreaterThanOrEqual(0.0, $value);
            $this->assertLessThan(1.0, $value);
        }
    }

    public function test_population_has_thirty_employees_with_twenty_two_field_workers(): void
    {
        $employees = $this->data()['employees'];

        $this->assertCount(30, $employees);
        $this->assertCount(22, array_filter($employees, fn (array $employee): bool => $employee['work_type'] === 'field'));
        $this->assertCount(30, array_unique(array_column($employees, 'number')));
        $this->assertCount(30, array_unique(array_column($employees, 'email')));
        foreach ($employees as $employee) {
            $this->assertMatchesRegularExpression('/^SIM-\d{3}$/', $employee['number']);
            $this->assertStringEndsWith('@simulasi.test', $employee['email']);
        }
    }

    public function test_attendance_rows_are_unique_and_inside_the_window_and_after_join_date(): void
    {
        $data = $this->data();
        $join = array_column($data['employees'], 'join_date', 'index');
        $seen = [];
        foreach ($data['attendances'] as $row) {
            $key = $row['employee'].'|'.$row['date'];
            $this->assertArrayNotHasKey($key, $seen, "Baris ganda {$key}");
            $seen[$key] = true;
            $this->assertGreaterThanOrEqual('2025-12-01', $row['date']);
            $this->assertLessThanOrEqual('2026-11-30', $row['date']);
            $this->assertGreaterThanOrEqual($join[$row['employee']], $row['date'], 'Absensi sebelum tanggal bergabung');
        }
    }

    public function test_check_times_are_possible_and_match_the_application_formulas(): void
    {
        foreach ($this->data()['attendances'] as $row) {
            if ($row['check_in'] === null) {
                $this->assertContains($row['status'], ['leave', 'sick', 'permission']);
                $this->assertNull($row['check_out']);
                $this->assertSame(0, $row['late_minutes']);

                continue;
            }
            $in = CarbonImmutable::parse($row['check_in']);
            $this->assertSame($row['date'], $in->format('Y-m-d'));
            $expectedLate = max(0, $in->hour * 60 + $in->minute - (AttendanceSimulator::SHIFT_START + AttendanceSimulator::TOLERANCE));
            $this->assertSame($expectedLate, $row['late_minutes']);
            $this->assertSame($expectedLate > 0 ? 'late' : 'present', $row['status']);

            if ($row['check_out'] === null) {
                $this->assertSame(0, $row['total_work_minutes']);

                continue;
            }
            $out = CarbonImmutable::parse($row['check_out']);
            $this->assertTrue($out->gt($in), 'check_out harus sesudah check_in');
            $this->assertLessThan(24 * 60, $in->diffInMinutes($out), 'Satu sesi kerja kurang dari 24 jam');
            $this->assertSame((int) $in->diffInMinutes($out), $row['total_work_minutes']);
            $endOfShift = $in->startOfDay()->addMinutes(AttendanceSimulator::SHIFT_END);
            $this->assertSame($out->lt($endOfShift) ? (int) $out->diffInMinutes($endOfShift) : 0, $row['early_leave_minutes']);
        }
    }

    public function test_no_one_is_present_on_official_holidays_and_leave_rows_cover_every_calendar_day_of_a_request(): void
    {
        $data = $this->data();
        $holidays = OfficialHolidays::dateSet();
        $statusByKey = [];
        foreach ($data['attendances'] as $row) {
            $this->assertFalse($row['check_in'] !== null && isset($holidays[$row['date']]), "Hadir pada libur resmi {$row['date']}");
            $statusByKey[$row['employee'].'|'.$row['date']] = $row['status'];
        }

        $expected = ['annual_leave' => 'leave', 'sick_leave' => 'sick', 'permission' => 'permission'];
        foreach ($data['leaves'] as $leave) {
            $this->assertCount($leave['total_days'], $leave['working_dates']);
            for ($date = CarbonImmutable::parse($leave['start']); $date->lte(CarbonImmutable::parse($leave['end'])); $date = $date->addDay()) {
                $this->assertSame($expected[$leave['type']], $statusByKey[$leave['employee'].'|'.$date->format('Y-m-d')] ?? null);
            }
        }
    }

    public function test_annual_leave_never_exceeds_the_quota_per_calendar_year(): void
    {
        $used = [];
        foreach ($this->data()['leaves'] as $leave) {
            if ($leave['type'] !== 'annual_leave') {
                continue;
            }
            foreach ($leave['working_dates'] as $date) {
                $key = $leave['employee'].'|'.substr($date, 0, 4);
                $used[$key] = ($used[$key] ?? 0) + 1;
            }
        }

        $this->assertNotEmpty($used);
        $this->assertLessThanOrEqual(AttendanceSimulator::ANNUAL_QUOTA, max($used));
    }

    public function test_weekend_attendance_exists_only_on_company_event_days_or_rare_office_overtime(): void
    {
        $data = $this->data();
        $eventDates = array_column($data['events'], 'date');
        $weekendWork = array_filter($data['attendances'], fn (array $row): bool => $row['check_in'] !== null && CarbonImmutable::parse($row['date'])->isWeekend());

        $this->assertNotEmpty($weekendWork);
        $field = array_column(array_filter($data['employees'], fn (array $employee): bool => $employee['work_type'] === 'field'), 'index');
        foreach ($weekendWork as $row) {
            $onEvent = in_array($row['date'], $eventDates, true);
            $this->assertTrue($onEvent || ! in_array($row['employee'], $field, true), 'Karyawan lapangan bekerja akhir pekan tanpa event');
        }
    }

    public function test_past_midnight_events_exist_and_their_crew_checks_out_after_midnight(): void
    {
        $data = $this->data();
        $dini = array_filter($data['events'], fn (array $event): bool => $event['kind'] === 'dini_hari');
        $this->assertGreaterThanOrEqual(5, count($dini));

        $byKey = [];
        foreach ($data['attendances'] as $row) {
            $byKey[$row['employee'].'|'.$row['date']] = $row;
        }
        $checked = 0;
        foreach ($dini as $event) {
            foreach ($event['crew'] as $index) {
                $row = $byKey[$index.'|'.$event['date']] ?? null;
                if ($row === null || $row['check_out'] === null) {
                    continue; // lupa absen pulang (3%)
                }
                $this->assertNotSame($event['date'], substr($row['check_out'], 0, 10), 'Pulang harus melewati tengah malam');
                $checked++;
            }
        }
        $this->assertGreaterThan(0, $checked);
    }

    public function test_replacement_day_off_schedules_have_no_attendance_row(): void
    {
        $data = $this->data();
        $keys = [];
        foreach ($data['attendances'] as $row) {
            $keys[$row['employee'].'|'.$row['date']] = true;
        }
        foreach ($data['schedules'] as $schedule) {
            $this->assertTrue($schedule['is_day_off']);
            $this->assertArrayNotHasKey($schedule['employee'].'|'.$schedule['date'], $keys);
        }
    }

    public function test_official_holiday_table_matches_the_verified_count_of_weekday_holidays(): void
    {
        $weekday = array_filter(OfficialHolidays::all(), fn (array $holiday): bool => ! CarbonImmutable::parse($holiday['date'])->isWeekend());

        $this->assertCount(13, $weekday);
        $this->assertSame([], array_filter(OfficialHolidays::all(), fn (array $holiday): bool => $holiday['type'] !== 'national'), 'Cuti bersama tidak didaftarkan sebagai libur');
        $this->assertCount(8, array_filter(OfficialHolidays::collective(), fn (array $holiday): bool => ! CarbonImmutable::parse($holiday['date'])->isWeekend()), 'Acuan cuti bersama hari kerja tetap 8');
    }
}
