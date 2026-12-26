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
 * Penilaian kedisiplinan karyawan dengan metode Simple Additive Weighting (SAW).
 *
 * Langkah: (1) metrik per karyawan per bulan dari data absensi, (2) rating 1-5 menurut skala kriteria,
 * (3) normalisasi pada rating: kriteria dengan rating 5 = terbaik (`rating_best_high`, mis. K1-K5) dan kriteria
 * benefit memakai r = R / R terbesar; kriteria cost lama (rating 1 = terbaik) memakai r = R terkecil / R,
 * (4) V = jumlah(bobot x r) / jumlah bobot (bobot boleh berupa poin bulat), (5) peringkat.
 * Peringkat semester dan tahunan = rata-rata V bulanan dari bulan yang punya data absensi dalam periode itu
 * (tahunan: 12 bulan yang berakhir pada bulan terpilih; semester: Januari-Juni atau Juli-Desember).
 *
 * Kriteria kedisiplinan K1-K5 (data nyata, aturan perusahaan): alpa, % hari terlambat, rata-rata menit lewat
 * toleransi, hutang jam kerja terhadap panjang shift, dan absen tidak lengkap. Terlambat = absen masuk pada atau
 * setelah jam masuk shift + toleransi (dibandingkan per menit). Hari WFH adalah hari kerja biasa dari rumah dan
 * dinilai seperti hari kantor (keputusan pemilik 2026-12-16). WFH tanpa jam masuk dan pulang dihitung hadir, absen
 * tidak lengkap, dan berhutang jam sepanjang shift (keputusan pemilik 2026-12-19). Dinas luar, meeting luar, dan kunjungan klien dihitung hadir tetapi tidak dinilai pada K2-K5. Hari setelah hari ini tidak dinilai.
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

    /** Mode kerja di luar kantor: hadir, tetapi jam masuk dan durasinya tidak dinilai (K2-K5). WFH tidak termasuk. */
    public const OFFSITE_WORK_MODES = ['business_trip', 'outside_meeting', 'client_visit'];

    /** Metrik yang dijumlahkan untuk periode lebih dari satu bulan. */
    private const SUMMABLE = ['late_early_minutes', 'incomplete_days', 'sick_permission_days', 'overtime_minutes', 'scheduled_days', 'leave_days', 'present_days', 'required_days', 'absent_days', 'overtime_days',
        'office_days', 'checkin_office_days', 'offsite_days', 'active_days', 'late_days', 'late_minutes_total', 'work_debt_minutes', 'extra_minutes', 'work_minutes'];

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
            'rating_best_high' => (bool) $criterion->rating_best_high,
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
            $extremes[$criterion['code']] = self::normalizesByMaximum($criterion) ? max($column ?: [1]) : min($column ?: [1]);
        }

        $weightSum = array_sum(array_column($scoring, 'weight')) ?: 1.0;
        $scored = [];
        foreach ($ratings as $employeeId => $employeeRatings) {
            $normalized = [];
            $total = 0.0;
            foreach ($scoring as $criterion) {
                $rating = $employeeRatings[$criterion['code']];
                $extreme = $extremes[$criterion['code']];
                $r = self::normalizesByMaximum($criterion) ? $rating / $extreme : $extreme / $rating;
                $normalized[$criterion['code']] = round($r, 6);
                $total += $criterion['weight'] * $r;
            }
            $scored[$employeeId] = ['ratings' => $employeeRatings, 'normalized' => $normalized, 'v' => round($total / $weightSum, 6)];
        }

        return $scored;
    }

    /**
     * r = R / R terbesar untuk kriteria benefit dan kriteria yang rating 5-nya terbaik; selain itu r = R terkecil / R.
     *
     * @param  array<string, mixed>  $criterion
     */
    public static function normalizesByMaximum(array $criterion): bool
    {
        return $criterion['type'] === 'benefit' || (bool) ($criterion['rating_best_high'] ?? false);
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

        $employees = $this->hasAttendanceData($start, $end) ? $this->assessableEmployees($start, $end) : collect();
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
     *
     * @return array{start: Carbon, end: Carbon, criteria: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, months: int}
     */
    public function calculateAnnual(int $endYear, int $endMonth, ?array $criteria = null): array
    {
        $lastMonth = Carbon::create($endYear, $endMonth, 1)->startOfDay();

        return $this->calculateSpan($lastMonth->copy()->subMonthsNoOverflow(11), $lastMonth, $criteria);
    }

    /**
     * Hitung peringkat semester: semester 1 = Januari-Juni, semester 2 = Juli-Desember.
     *
     * @return array{start: Carbon, end: Carbon, criteria: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, months: int}
     */
    public function calculateSemester(int $year, int $semester, ?array $criteria = null): array
    {
        $firstMonth = Carbon::create($year, $semester === 2 ? 7 : 1, 1)->startOfDay();

        return $this->calculateSpan($firstMonth, $firstMonth->copy()->addMonthsNoOverflow(5), $criteria);
    }

    /**
     * Rata-rata V bulanan dari $firstMonth sampai $lastMonth. Bulan tanpa data absensi sama sekali dan bulan setelah
     * bulan ini dilewati; karyawan yang tidak dapat dinilai pada suatu bulan (tanpa hari wajib) dilewati bulan itu saja.
     * Metrik ditampilkan sebagai jumlah periode; persentase dan rata-rata dihitung ulang dari jumlahnya.
     *
     * @return array{start: Carbon, end: Carbon, criteria: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, months: int}
     */
    public function calculateSpan(Carbon $firstMonth, Carbon $lastMonth, ?array $criteria = null): array
    {
        $criteria ??= $this->criteriaSnapshot($this->activeCriteria());
        $currentMonth = now()->startOfMonth()->startOfDay();

        $perEmployee = [];
        foreach (CarbonPeriod::create($firstMonth, '1 month', $lastMonth) as $monthStart) {
            if ($monthStart->gt($currentMonth)) {
                break;
            }
            $month = $this->calculateMonth($monthStart->year, $monthStart->month, $criteria);
            foreach ($month['rows'] as $employeeId => $row) {
                $perEmployee[$employeeId][$monthStart->format('Y-m')] = $row;
            }
        }

        $rows = [];
        foreach ($perEmployee as $employeeId => $months) {
            $metrics = array_fill_keys(self::SUMMABLE, 0);
            $ratingSums = array_fill_keys(array_column($criteria, 'code'), 0);
            $monthlyValues = [];
            foreach ($months as $label => $row) {
                foreach (self::SUMMABLE as $key) {
                    $metrics[$key] += $row['metrics'][$key] ?? 0;
                }
                foreach ($row['ratings'] as $code => $rating) {
                    $ratingSums[$code] += $rating;
                }
                $monthlyValues[$label] = $row['v'];
            }
            $count = count($months);
            $rows[(int) $employeeId] = ['employee_id' => (int) $employeeId, 'months_counted' => $count, 'metrics' => self::derivedMetrics($metrics), 'ratings' => array_map(fn ($sum): float => round($sum / $count, 2), $ratingSums), 'normalized' => null, 'monthly_values' => $monthlyValues, 'v' => round(array_sum($monthlyValues) / $count, 6)];
        }

        $ranks = self::rank(array_map(fn (array $row): float => $row['v'], $rows));
        foreach ($rows as $employeeId => $row) {
            $rows[$employeeId]['rank_no'] = $ranks[$employeeId];
        }
        uasort($rows, fn (array $a, array $b): int => [$a['rank_no'], $a['employee_id']] <=> [$b['rank_no'], $b['employee_id']]);

        $months = $firstMonth->diffInMonths($lastMonth) + 1;

        return ['start' => $firstMonth->copy(), 'end' => $lastMonth->copy()->endOfMonth()->startOfDay(), 'criteria' => $criteria, 'rows' => $rows, 'months' => (int) round($months)];
    }

    /**
     * Lengkapi metrik turunan (persentase, rata-rata, jam) dari metrik dasar berupa hitungan hari dan menit.
     *
     * @param  array<string, int|float>  $base
     * @return array<string, mixed>
     */
    public static function derivedMetrics(array $base): array
    {
        $base['attendance_rate'] = $base['required_days'] > 0 ? round($base['present_days'] / $base['required_days'] * 100, 2) : null;
        $base['late_day_rate'] = $base['checkin_office_days'] > 0 ? round($base['late_days'] / $base['checkin_office_days'] * 100, 2) : 0.0;
        $base['late_minutes_avg'] = $base['late_days'] > 0 ? round($base['late_minutes_total'] / $base['late_days'], 2) : 0.0;
        $base['work_debt_hours'] = round($base['work_debt_minutes'] / 60, 2);
        $base['extra_hours'] = round($base['extra_minutes'] / 60, 2);
        $base['work_hours'] = round($base['work_minutes'] / 60, 2);

        return $base;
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
     * Semester disimpan dengan bulan akhirnya: 6 (Januari-Juni) atau 12 (Juli-Desember).
     */
    public function generateSemester(int $year, int $semester): SawRun
    {
        $result = $this->calculateSemester($year, $semester);

        return $this->persist(SawRun::PERIOD_SEMESTER, $year, $semester === 2 ? 12 : 6, 6, $result);
    }

    /**
     * Ada data absensi (baris apa pun) pada rentang tanggal. Bulan tanpa data sama sekali tidak dinilai, agar bulan
     * sebelum data mulai dicatat atau diimpor tidak terbaca sebagai alpa sebulan penuh.
     */
    public function hasAttendanceData(Carbon $start, Carbon $end): bool
    {
        return Attendance::query()->whereDate('attendance_date', '>=', $start->toDateString())->whereDate('attendance_date', '<=', $end->toDateString())->exists();
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    public function exportRows(SawRun $run): array
    {
        return SawResult::query()->where('run_id', $run->id)->with(['employee.department', 'employee.position'])->orderBy('rank_no')->orderBy('employee_id')->get()
            ->map(function (SawResult $result) use ($run): array {
                $metrics = $result->metrics;
                $row = [$result->rank_no, $result->employee?->employee_number, $result->employee?->full_name, $result->employee?->department?->name, $result->employee?->position?->name, $metrics['active_days'] ?? null, $metrics['work_hours'] ?? null];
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
                array_push($row, $metrics['extra_hours'] ?? null, $metrics['offsite_days'] ?? null, $metrics['leave_days'] ?? null, $metrics['sick_permission_days'] ?? null, $result->months_counted);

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
        $headers = ['Peringkat', 'NIK', 'Nama Karyawan', 'Departemen', 'Posisi', 'Hari Kerja Aktif', 'Total Jam Kerja'];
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
        array_push($headers, 'Jam Lebih (informasi)', 'Dinas/Tugas Luar (hari)', 'Cuti (hari)', 'Sakit/Izin (hari)', 'Bulan Dinilai');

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
            ->nonDemo()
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
        $attendances = Attendance::query()->with(['status', 'shift', 'checkInWorkMode', 'checkOutWorkMode'])->whereIn('employee_id', $ids)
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
        $count = array_fill_keys(self::SUMMABLE, 0);

        foreach ($period as $date) {
            if ($date->gt($today)) {
                break;
            }
            $key = $date->toDateString();
            $attendance = $attendancesByDate->get($key);
            $status = $attendance?->status?->description;

            if ($this->isScheduledDay($employee, $date, $schedules->get($employee->id.'|'.$key), isset($holidays[$key]))) {
                $count['scheduled_days']++;
                if ($attendance === null) {
                    continue;
                }
                if ($status === 'leave') {
                    $count['leave_days']++;

                    continue;
                }
                if (in_array($status, ['sick', 'permission'], true)) {
                    $count['sick_permission_days']++;

                    continue;
                }
                $hasIn = $attendance->check_in_at !== null;
                $hasOut = $attendance->check_out_at !== null;
                $offsite = $this->isOffsite($attendance);
                $remoteWithoutTime = ! $hasIn && ! $hasOut && $this->workMode($attendance) === 'wfh';
                if (! $hasIn && ! $hasOut && ! $offsite && ! $remoteWithoutTime) {
                    continue;
                }

                $count['present_days']++;
                if ($remoteWithoutTime) {
                    // WFH tanpa jam: absen tidak lengkap, dan jam kerja sehari itu menjadi hutang karena tidak tercatat.
                    $count['office_days']++;
                    if (! $date->isSameDay($today)) {
                        $count['incomplete_days']++;
                        $count['work_debt_minutes'] += $this->shiftLengthMinutes($attendance->shift ?? $employee->shift) ?? 0;
                    }

                    continue;
                }
                if ($offsite) {
                    $count['offsite_days']++;
                    if ($hasIn && $hasOut) {
                        $count['work_minutes'] += $this->durationMinutes($attendance);
                    }

                    continue;
                }

                $count['office_days']++;
                $count['late_early_minutes'] += (int) $attendance->late_minutes + (int) $attendance->early_leave_minutes;
                $shift = $attendance->shift ?? $employee->shift;
                if ($hasIn) {
                    $count['checkin_office_days']++;
                    $late = $this->minutesAfterTolerance($attendance, $shift);
                    if ($late !== null && $late >= 0) {
                        $count['late_days']++;
                        $count['late_minutes_total'] += $late;
                    }
                }
                if (! $hasIn || ! $hasOut) {
                    if (! $date->isSameDay($today)) {
                        $count['incomplete_days']++;
                    }

                    continue;
                }

                $duration = $this->durationMinutes($attendance);
                $count['work_minutes'] += $duration;
                $target = $this->shiftLengthMinutes($shift);
                if ($target !== null) {
                    $count['work_debt_minutes'] += max(0, $target - $duration);
                    $count['extra_minutes'] += max(0, $duration - $target);
                }
                $extra = $this->overtimeAfterShift($attendance, $employee);
                if ($extra >= $overtimeMin) {
                    $count['overtime_minutes'] += $extra;
                    $count['overtime_days']++;
                }
            } elseif ($attendance !== null && $attendance->check_in_at !== null && $attendance->check_out_at !== null) {
                $count['overtime_minutes'] += max(0, $this->durationMinutes($attendance));
                $count['overtime_days']++;
            }
        }

        $requiredDays = $count['scheduled_days'] - $count['leave_days'] - $count['sick_permission_days'];
        $count['required_days'] = max(0, $requiredDays);
        $count['absent_days'] = max(0, $requiredDays - $count['present_days']);
        $count['active_days'] = $count['present_days'];

        return self::derivedMetrics($count);
    }

    /**
     * WFH, dinas luar, meeting luar, atau kunjungan klien menurut mode kerja absen masuk (atau absen pulang bila
     * absen masuk kosong).
     */
    private function isOffsite(Attendance $attendance): bool
    {
        return in_array($this->workMode($attendance), self::OFFSITE_WORK_MODES, true);
    }

    private function workMode(Attendance $attendance): ?string
    {
        return $attendance->checkInWorkMode?->description ?? ($attendance->check_in_at === null ? $attendance->checkOutWorkMode?->description : null);
    }

    /**
     * Menit absen masuk setelah batas jam masuk shift + toleransi, dibandingkan per menit (detik diabaikan).
     * Negatif = tepat waktu; 0 = tepat pada batas (sudah terlambat menurut aturan perusahaan); null = tanpa shift.
     */
    private function minutesAfterTolerance(Attendance $attendance, $shift): ?int
    {
        if ($shift === null || $shift->start_time === null || $attendance->check_in_at === null) {
            return null;
        }
        $limit = Carbon::parse($attendance->attendance_date->toDateString().' '.$shift->start_time)->addMinutes((int) $shift->late_tolerance_minutes);
        $checkIn = $attendance->check_in_at->copy()->startOfMinute();

        return $checkIn->lt($limit) ? -1 : intdiv($checkIn->getTimestamp() - $limit->getTimestamp(), 60);
    }

    /**
     * Panjang shift dalam menit = target durasi kerja harian (shift 08.00-17.00 = 540 menit = 9 jam).
     */
    private function shiftLengthMinutes($shift): ?int
    {
        if ($shift === null || $shift->start_time === null || $shift->end_time === null) {
            return null;
        }
        $start = Carbon::parse('2000-01-01 '.$shift->start_time);
        $end = Carbon::parse('2000-01-01 '.$shift->end_time);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return intdiv($end->getTimestamp() - $start->getTimestamp(), 60);
    }

    private function durationMinutes(Attendance $attendance): int
    {
        return max(0, intdiv($attendance->check_out_at->copy()->startOfMinute()->getTimestamp() - $attendance->check_in_at->copy()->startOfMinute()->getTimestamp(), 60));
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

        return $employee->shift?->appliesOn($date) ?? $date->isWeekday();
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
