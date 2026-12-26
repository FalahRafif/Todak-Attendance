<?php

namespace App\Services\Hrd;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\SawCriterion;
use App\Models\SawResult;
use App\Models\SawRun;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penilaian kinerja karyawan dengan metode Simple Additive Weighting (SAW).
 *
 * Langkah: (1) metrik per karyawan per bulan dari data absensi, (2) rating 1-5 menurut skala kriteria,
 * (3) normalisasi benefit r = x / max dan cost r = min / x pada rating, (4) V = sum(bobot x r),
 * (5) peringkat. Peringkat tahunan = rata-rata V bulanan dari 12 bulan yang berakhir pada bulan terpilih.
 *
 * Hari terjadwal (hari wajib) ditentukan dari jadwal karyawan (employee_schedules), hari libur (holidays),
 * dan hari berlaku shift (shifts.applicable_days). Kerja pada hari tidak terjadwal tidak masuk kehadiran
 * (C1), tetapi dihitung penuh sebagai lembur (C5).
 *
 * Kriteria bonus (kolom `is_bonus`, bawaan: lembur C5) diberi rating dan ditampilkan, tetapi tidak masuk bobot,
 * nilai V, dan peringkat: fokus penilaian adalah jam kerja, lembur hanya bonus (keputusan pemilik).
 */
class SawService
{
    public const DEFAULT_OVERTIME_MIN_MINUTES = 30;

    /**
     * @return Collection<int, SawCriterion>
     */
    public function activeCriteria(): Collection
    {
        return SawCriterion::query()->with('scales')->where('is_active', true)->orderBy('sort_order')->get();
    }

    /**
     * Bentuk array kriteria (juga disimpan sebagai snapshot di saw_runs) agar hasil lama tetap dapat direproduksi
     * walaupun bobot atau skala diubah kemudian.
     *
     * @param  Collection<int, SawCriterion>  $criteria
     * @return array<int, array<string, mixed>>
     */
    public function criteriaSnapshot(Collection $criteria): array
    {
        return $criteria->map(fn (SawCriterion $criterion): array => [
            'code' => $criterion->code,
            'name' => $criterion->name,
            'metric_key' => $criterion->metric_key,
            'unit' => $criterion->unit,
            'type' => $criterion->type,
            'weight' => $criterion->is_bonus ? 0.0 : (float) $criterion->weight,
            'is_bonus' => (bool) $criterion->is_bonus,
            'scales' => $criterion->scales->map(fn ($scale): array => ['rating' => (int) $scale->rating, 'min_value' => (float) $scale->min_value])->values()->all(),
        ])->values()->all();
    }

    /**
     * Rating = pita dengan min_value terbesar yang tidak melebihi nilai. Di bawah semua batas, rating pita terendah.
     *
     * @param  array<int, array{rating: int, min_value: float}>  $scales
     */
    public static function rate(array $scales, float $value): int
    {
        $value = round($value, 2);
        $rating = null;
        $bestMin = null;
        $lowest = null;

        foreach ($scales as $scale) {
            if ($lowest === null || $scale['min_value'] < $lowest['min_value']) {
                $lowest = $scale;
            }
            if ($value >= $scale['min_value'] && ($bestMin === null || $scale['min_value'] > $bestMin)) {
                $bestMin = $scale['min_value'];
                $rating = $scale['rating'];
            }
        }

        return (int) ($rating ?? $lowest['rating'] ?? 1);
    }

    /**
     * Inti SAW. Masukan: nilai metrik per karyawan. Keluaran: rating, nilai ternormalisasi, dan V per karyawan.
     * V dibagi jumlah bobot kriteria yang masuk skor sehingga tetap benar bila jumlah bobot tidak tepat 1.
     * Kriteria bonus (`is_bonus`) tetap diberi rating agar dapat ditampilkan, tetapi tidak dinormalkan dan tidak
     * ikut nilai V maupun peringkat.
     *
     * @param  array<int, array<string, mixed>>  $criteria  bentuk snapshot
     * @param  array<int|string, array<string, mixed>>  $metricsByEmployee
     * @return array<int|string, array{ratings: array<string, int>, normalized: array<string, float>, v: float}>
     */
    public static function score(array $criteria, array $metricsByEmployee): array
    {
        $ratings = [];
        foreach ($metricsByEmployee as $employeeId => $metrics) {
            foreach ($criteria as $criterion) {
                $ratings[$employeeId][$criterion['code']] = self::rate($criterion['scales'], (float) ($metrics[$criterion['metric_key']] ?? 0));
            }
        }

        $scoring = self::scoringCriteria($criteria);
        $extremes = [];
        foreach ($scoring as $criterion) {
            $column = array_column($ratings, $criterion['code']);
            $extremes[$criterion['code']] = $criterion['type'] === 'benefit' ? max($column ?: [1]) : min($column ?: [1]);
        }

        $weightSum = array_sum(array_column($scoring, 'weight')) ?: 1.0;
        $scored = [];
        foreach ($ratings as $employeeId => $employeeRatings) {
            $normalized = [];
            $total = 0.0;
            foreach ($scoring as $criterion) {
                $rating = $employeeRatings[$criterion['code']];
                $extreme = $extremes[$criterion['code']];
                $r = $criterion['type'] === 'benefit' ? $rating / $extreme : $extreme / $rating;
                $normalized[$criterion['code']] = round($r, 6);
                $total += $criterion['weight'] * $r;
            }
            $scored[$employeeId] = ['ratings' => $employeeRatings, 'normalized' => $normalized, 'v' => round($total / $weightSum, 6)];
        }

        return $scored;
    }

    /**
     * Kriteria yang masuk nilai V (bukan bonus). Snapshot lama tanpa kunci `is_bonus` dianggap masuk skor.
     *
     * @param  array<int, array<string, mixed>>  $criteria
     * @return array<int, array<string, mixed>>
     */
    public static function scoringCriteria(array $criteria): array
    {
        return array_values(array_filter($criteria, fn (array $criterion): bool => ! ($criterion['is_bonus'] ?? false)));
    }

    /**
     * Kriteria bonus: dihitung dan ditampilkan, tetapi tidak masuk nilai V dan peringkat.
     *
     * @param  array<int, array<string, mixed>>  $criteria
     * @return array<int, array<string, mixed>>
     */
    public static function bonusCriteria(array $criteria): array
    {
        return array_values(array_filter($criteria, fn (array $criterion): bool => (bool) ($criterion['is_bonus'] ?? false)));
    }

    /**
     * Peringkat kompetisi (1, 2, 2, 4): nilai V yang sama (6 desimal) mendapat peringkat sama.
     * Urutan tampil untuk V yang sama mengikuti urutan masukan.
     *
     * @param  array<int|string, float>  $values  employee_id => V
     * @return array<int|string, int>  employee_id => peringkat
     */
    public static function rank(array $values): array
    {
        $ids = array_keys($values);
        usort($ids, fn ($a, $b): int => $values[$b] <=> $values[$a]);

        $ranks = [];
        $previous = null;
        $currentRank = 0;
        foreach ($ids as $position => $id) {
            if ($previous === null || round($values[$id], 6) !== round($previous, 6)) {
                $currentRank = $position + 1;
            }
            $ranks[$id] = $currentRank;
            $previous = $values[$id];
        }

        return $ranks;
    }

    /**
     * Hitung satu bulan tanpa menyimpan.
     *
     * @return array{start: Carbon, end: Carbon, criteria: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>}
     */
    public function calculateMonth(int $year, int $month, ?array $criteria = null): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $criteria ??= $this->criteriaSnapshot($this->activeCriteria());

        $employees = $this->assessableEmployees($start, $end);
        $metrics = array_filter($this->collectMetrics($employees, $start, $end), fn (array $item): bool => $item['required_days'] > 0);
        $scored = self::score($criteria, $metrics);
        $ranks = self::rank(array_map(fn (array $item): float => $item['v'], $scored));

        $rows = [];
        foreach ($scored as $employeeId => $item) {
            $rows[(int) $employeeId] = ['employee_id' => (int) $employeeId, 'months_counted' => 1, 'metrics' => $metrics[$employeeId], 'ratings' => $item['ratings'], 'normalized' => $item['normalized'], 'monthly_values' => null, 'v' => $item['v'], 'rank_no' => $ranks[$employeeId]];
        }
        uasort($rows, fn (array $a, array $b): int => [$a['rank_no'], $a['employee_id']] <=> [$b['rank_no'], $b['employee_id']]);

        return ['start' => $start, 'end' => $end, 'criteria' => $criteria, 'rows' => $rows];
    }

    /**
     * Hitung peringkat tahunan: rata-rata V bulanan dari 12 bulan yang berakhir pada $endYear-$endMonth.
     * Karyawan yang tidak dapat dinilai pada suatu bulan (tanpa hari wajib) dilewati bulan itu saja.
     *
     * @return array{start: Carbon, end: Carbon, criteria: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, months: int}
     */
    public function calculateAnnual(int $endYear, int $endMonth, ?array $criteria = null): array
    {
        $criteria ??= $this->criteriaSnapshot($this->activeCriteria());
        $lastMonth = Carbon::create($endYear, $endMonth, 1)->startOfDay();
        $firstMonth = $lastMonth->copy()->subMonthsNoOverflow(11);

        $perEmployee = [];
        foreach (CarbonPeriod::create($firstMonth, '1 month', $lastMonth) as $monthStart) {
            $month = $this->calculateMonth($monthStart->year, $monthStart->month, $criteria);
            foreach ($month['rows'] as $employeeId => $row) {
                $perEmployee[$employeeId][$monthStart->format('Y-m')] = $row;
            }
        }

        $summable = ['late_early_minutes', 'incomplete_days', 'sick_permission_days', 'overtime_minutes', 'scheduled_days', 'leave_days', 'present_days', 'required_days', 'absent_days', 'overtime_days'];
        $rows = [];
        foreach ($perEmployee as $employeeId => $months) {
            $metrics = array_fill_keys($summable, 0);
            $ratingSums = array_fill_keys(array_column($criteria, 'code'), 0);
            $monthlyValues = [];
            foreach ($months as $label => $row) {
                foreach ($summable as $key) {
                    $metrics[$key] += $row['metrics'][$key];
                }
                foreach ($row['ratings'] as $code => $rating) {
                    $ratingSums[$code] += $rating;
                }
                $monthlyValues[$label] = $row['v'];
            }
            $count = count($months);
            $metrics['attendance_rate'] = $metrics['required_days'] > 0 ? round($metrics['present_days'] / $metrics['required_days'] * 100, 2) : null;
            $rows[(int) $employeeId] = ['employee_id' => (int) $employeeId, 'months_counted' => $count, 'metrics' => $metrics, 'ratings' => array_map(fn ($sum): float => round($sum / $count, 2), $ratingSums), 'normalized' => null, 'monthly_values' => $monthlyValues, 'v' => round(array_sum($monthlyValues) / $count, 6)];
        }

        $ranks = self::rank(array_map(fn (array $row): float => $row['v'], $rows));
        foreach ($rows as $employeeId => $row) {
            $rows[$employeeId]['rank_no'] = $ranks[$employeeId];
        }
        uasort($rows, fn (array $a, array $b): int => [$a['rank_no'], $a['employee_id']] <=> [$b['rank_no'], $b['employee_id']]);

        return ['start' => $firstMonth, 'end' => $lastMonth->copy()->endOfMonth()->startOfDay(), 'criteria' => $criteria, 'rows' => $rows, 'months' => 12];
    }

    public function generateMonthly(int $year, int $month): SawRun
    {
        $result = $this->calculateMonth($year, $month);

        return $this->persist(SawRun::PERIOD_MONTHLY, $year, $month, 1, $result);
    }

    public function generateAnnual(int $endYear, int $endMonth): SawRun
    {
        $result = $this->calculateAnnual($endYear, $endMonth);

        return $this->persist(SawRun::PERIOD_ANNUAL, $endYear, $endMonth, 12, $result);
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function exportRows(SawRun $run): array
    {
        return SawResult::query()->where('run_id', $run->id)->with(['employee.department', 'employee.position'])->orderBy('rank_no')->orderBy('employee_id')->get()
            ->map(function (SawResult $result) use ($run): array {
                $row = [$result->rank_no, $result->employee?->employee_number, $result->employee?->full_name, $result->employee?->department?->name, $result->employee?->position?->name, $result->months_counted];
                $snapshot = $run->criteria_snapshot;
                foreach (self::scoringCriteria($snapshot) as $criterion) {
                    $row[] = $result->metrics[$criterion['metric_key']] ?? null;
                    $row[] = $result->ratings[$criterion['code']] ?? null;
                }
                $row[] = number_format($result->preference_value, 6, '.', '');
                foreach (self::bonusCriteria($snapshot) as $criterion) {
                    $row[] = $result->metrics[$criterion['metric_key']] ?? null;
                    $row[] = $result->ratings[$criterion['code']] ?? null;
                }

                return $row;
            })->all();
    }

    /**
     * Urutan kolom: kriteria yang masuk skor, nilai V, lalu kriteria bonus (tidak masuk nilai V).
     *
     * @return array<int, string>
     */
    public function exportHeaders(SawRun $run): array
    {
        $headers = ['Peringkat', 'NIK', 'Nama Karyawan', 'Departemen', 'Posisi', 'Bulan Dinilai'];
        $snapshot = $run->criteria_snapshot;
        foreach (self::scoringCriteria($snapshot) as $criterion) {
            $headers[] = $criterion['code'].' '.$criterion['name'].' ('.$criterion['unit'].')';
            $headers[] = $criterion['code'].' Rating';
        }
        $headers[] = 'Nilai Preferensi V';
        foreach (self::bonusCriteria($snapshot) as $criterion) {
            $headers[] = 'Bonus '.$criterion['code'].' '.$criterion['name'].' ('.$criterion['unit'].')';
            $headers[] = 'Bonus '.$criterion['code'].' Rating';
        }

        return $headers;
    }

    /**
     * Karyawan aktif yang punya akun dan bekerja (bergabung dan belum berakhir) pada sebagian periode.
     *
     * @return Collection<int, Employee>
     */
    public function assessableEmployees(Carbon $start, Carbon $end): Collection
    {
        return Employee::query()
            ->with('shift')
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->where(fn ($query) => $query->whereNull('join_date')->orWhereDate('join_date', '<=', $end->toDateString()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $start->toDateString()))
            ->orderBy('id')
            ->get();
    }

    /**
     * Metrik semua karyawan pada rentang tanggal. Karyawan tanpa hari wajib tetap dikembalikan (required_days = 0)
     * agar pemanggil dapat melewatinya.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array<string, mixed>>
     */
    public function collectMetrics(Collection $employees, Carbon $start, Carbon $end): array
    {
        if ($employees->isEmpty()) {
            return [];
        }

        $ids = $employees->pluck('id')->all();
        $attendances = Attendance::query()->with(['status', 'shift'])->whereIn('employee_id', $ids)
            ->whereDate('attendance_date', '>=', $start->toDateString())->whereDate('attendance_date', '<=', $end->toDateString())
            ->get()->groupBy('employee_id');
        $schedules = EmployeeSchedule::query()->whereIn('employee_id', $ids)
            ->whereDate('schedule_date', '>=', $start->toDateString())->whereDate('schedule_date', '<=', $end->toDateString())
            ->get()->keyBy(fn (EmployeeSchedule $schedule): string => $schedule->employee_id.'|'.$schedule->schedule_date->toDateString());
        $holidays = Holiday::query()->whereDate('holiday_date', '>=', $start->toDateString())->whereDate('holiday_date', '<=', $end->toDateString())
            ->get()->mapWithKeys(fn (Holiday $holiday): array => [$holiday->holiday_date->toDateString() => true])->all();
        $overtimeMin = $this->overtimeMinMinutes();
        $today = now()->startOfDay();
        $period = CarbonPeriod::create($start, $end);

        $result = [];
        foreach ($employees as $employee) {
            $byDate = ($attendances->get($employee->id) ?? collect())->keyBy(fn (Attendance $attendance): string => $attendance->attendance_date->toDateString());
            $result[$employee->id] = $this->employeeMetrics($employee, $period, $byDate, $schedules, $holidays, $overtimeMin, $today);
        }

        return $result;
    }

    /**
     * @param  Collection<string, Attendance>  $attendancesByDate
     * @param  Collection<string, EmployeeSchedule>  $schedules
     * @param  array<string, bool>  $holidays
     * @return array<string, mixed>
     */
    private function employeeMetrics(Employee $employee, CarbonPeriod $period, Collection $attendancesByDate, Collection $schedules, array $holidays, int $overtimeMin, Carbon $today): array
    {
        $scheduledDays = 0;
        $leaveDays = 0;
        $sickPermissionDays = 0;
        $presentDays = 0;
        $lateEarlyMinutes = 0;
        $incompleteDays = 0;
        $overtimeMinutes = 0;
        $overtimeDays = 0;

        foreach ($period as $date) {
            $key = $date->toDateString();
            $attendance = $attendancesByDate->get($key);
            $status = $attendance?->status?->description;

            if ($this->isScheduledDay($employee, $date, $schedules->get($employee->id.'|'.$key), isset($holidays[$key]))) {
                $scheduledDays++;
                if ($attendance === null) {
                    continue;
                }
                if ($status === 'leave') {
                    $leaveDays++;

                    continue;
                }
                if (in_array($status, ['sick', 'permission'], true)) {
                    $sickPermissionDays++;

                    continue;
                }
                if ($attendance->check_in_at === null) {
                    continue;
                }

                $presentDays++;
                $lateEarlyMinutes += (int) $attendance->late_minutes + (int) $attendance->early_leave_minutes;
                if ($attendance->check_out_at === null) {
                    if (! $date->isSameDay($today)) {
                        $incompleteDays++;
                    }

                    continue;
                }
                $extra = $this->overtimeAfterShift($attendance, $employee);
                if ($extra >= $overtimeMin) {
                    $overtimeMinutes += $extra;
                    $overtimeDays++;
                }
            } elseif ($attendance !== null && $attendance->check_in_at !== null && $attendance->check_out_at !== null) {
                $overtimeMinutes += max(0, intdiv($attendance->check_out_at->getTimestamp() - $attendance->check_in_at->getTimestamp(), 60));
                $overtimeDays++;
            }
        }

        $requiredDays = $scheduledDays - $leaveDays - $sickPermissionDays;

        return [
            'attendance_rate' => $requiredDays > 0 ? round($presentDays / $requiredDays * 100, 2) : null,
            'late_early_minutes' => $lateEarlyMinutes,
            'incomplete_days' => $incompleteDays,
            'sick_permission_days' => $sickPermissionDays,
            'overtime_minutes' => $overtimeMinutes,
            'scheduled_days' => $scheduledDays,
            'leave_days' => $leaveDays,
            'present_days' => $presentDays,
            'required_days' => max(0, $requiredDays),
            'absent_days' => max(0, $requiredDays - $presentDays),
            'overtime_days' => $overtimeDays,
        ];
    }

    private function isScheduledDay(Employee $employee, Carbon $date, ?EmployeeSchedule $schedule, bool $isHoliday): bool
    {
        if ($employee->join_date !== null && $date->lt($employee->join_date->copy()->startOfDay())) {
            return false;
        }
        if ($employee->end_date !== null && $date->gt($employee->end_date->copy()->startOfDay())) {
            return false;
        }
        if ($schedule !== null) {
            return ! $schedule->is_day_off;
        }
        if ($isHoliday) {
            return false;
        }

        $applicable = $employee->shift?->applicable_days ?: 'weekday';

        return match ($applicable) {
            'all' => true,
            'weekend' => $date->isWeekend(),
            'custom' => in_array(strtolower($date->englishDayOfWeek), (array) ($employee->shift?->custom_days ?? []), true),
            default => $date->isWeekday(),
        };
    }

    /**
     * Menit setelah jam pulang shift pada tanggal absensi (shift malam: jam pulang hari berikutnya).
     */
    private function overtimeAfterShift(Attendance $attendance, Employee $employee): int
    {
        $shift = $attendance->shift ?? $employee->shift;
        if ($shift === null || $shift->end_time === null || $attendance->check_out_at === null) {
            return 0;
        }

        $day = $attendance->attendance_date->toDateString();
        $shiftEnd = Carbon::parse($day.' '.$shift->end_time);
        if ($shift->is_overnight && $shift->start_time !== null && $shiftEnd->lte(Carbon::parse($day.' '.$shift->start_time))) {
            $shiftEnd->addDay();
        }

        return max(0, intdiv($attendance->check_out_at->getTimestamp() - $shiftEnd->getTimestamp(), 60));
    }

    private function overtimeMinMinutes(): int
    {
        $value = Setting::query()->where('group_id', 'saw')->where('code', 'OVERTIME_MIN_MINUTES')->value('value');

        return is_numeric($value) ? (int) $value : self::DEFAULT_OVERTIME_MIN_MINUTES;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function persist(string $type, int $year, int $month, int $months, array $result): SawRun
    {
        return DB::transaction(function () use ($type, $year, $month, $months, $result): SawRun {
            $run = SawRun::query()->withInactive()->firstOrNew(['period_type' => $type, 'year' => $year, 'month' => $month]);
            if (! $run->exists) {
                $run->uuid = (string) Str::uuid();
            }
            $run->delete_status = false;
            $run->deleted_at = null;
            $run->deleted_by = null;
            $run->start_date = $result['start'];
            $run->end_date = $result['end'];
            $run->months_in_period = $months;
            $run->total_employees = count($result['rows']);
            $run->criteria_snapshot = $result['criteria'];
            $run->generated_at = now();
            $run->generated_by = auth()->id();
            $run->save();

            SawResult::query()->withInactive()->where('run_id', $run->id)->delete();
            foreach ($result['rows'] as $row) {
                SawResult::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'run_id' => $run->id,
                    'employee_id' => $row['employee_id'],
                    'months_counted' => $row['months_counted'],
                    'metrics' => $row['metrics'],
                    'ratings' => $row['ratings'],
                    'normalized' => $row['normalized'],
                    'monthly_values' => $row['monthly_values'],
                    'preference_value' => $row['v'],
                    'rank_no' => $row['rank_no'],
                ]);
            }

            return $run;
        });
    }
}
