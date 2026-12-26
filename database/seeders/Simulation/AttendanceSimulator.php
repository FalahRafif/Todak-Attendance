<?php

namespace Database\Seeders\Simulation;

use Carbon\CarbonImmutable;

/**
 * Pembangkit data absensi sintetis 30 karyawan x 12 bulan (1 Des 2025 - 30 Nov 2026) untuk contoh penilaian SAW.
 * Murni (tanpa database) dan berbenih tetap. SEMUA PARAMETER ADALAH ASUMSI PENULIS, bukan hasil pengukuran
 * pada perusahaan nyata; lihat 02-artikel-ilmiah-0839/kelompok/kerja/rancangan-seeder_v01.md pada repo dokumen.
 *
 * Aturan hitung mengikuti aplikasi: late_minutes = menit sesudah (jam masuk + toleransi 15), early_leave_minutes =
 * jam pulang shift dikurangi jam pulang, total_work_minutes = pulang dikurangi masuk, alpa = tidak ada baris,
 * lupa absen pulang = check_out kosong, cuti/sakit/izin = baris tanpa check_in untuk SETIAP tanggal pengajuan
 * (termasuk akhir pekan di dalam rentang, seperti HrdService::syncLeaveAttendances).
 */
final class AttendanceSimulator
{
    public const SEED = 20261206;

    public const SHIFT_START = 480;      // 08:00 (menit sejak tengah malam)

    public const SHIFT_END = 1020;       // 17:00

    public const TOLERANCE = 15;

    public const ANNUAL_QUOTA = 12;

    /** Susunan populasi: [perilaku, jenis kerja, jumlah]. 22 lapangan + 8 kantor = 30. */
    private const ROSTER = [
        ['teladan', 'field', 4], ['teladan', 'office', 3],
        ['sibuk_event', 'field', 4],
        ['sering_terlambat', 'field', 3], ['sering_terlambat', 'office', 1],
        ['mudah_sakit', 'field', 2], ['mudah_sakit', 'office', 1],
        ['lupa_pulang', 'field', 2], ['lupa_pulang', 'office', 1],
        ['menurun', 'field', 1], ['menurun', 'office', 1],
        ['baru', 'field', 2],
        ['cuti_terencana', 'field', 2], ['cuti_terencana', 'office', 1],
        ['alpa_sporadis', 'field', 1],
        ['pulang_awal', 'field', 1],
    ];

    /** mu = rata-rata selisih datang terhadap 08:00 (menit), sd = simpangan; sisanya peluang per hari kerja. */
    private const DEFAULTS = ['mu' => -5.0, 'sd' => 8.0, 'sick' => 0.014, 'perm' => 0.006, 'alpa' => 0.005, 'forget' => 0.04, 'early' => 0.03, 'event_w' => 1.0, 'leave_blocks' => 0];

    private const BEHAVIORS = [
        'teladan' => ['mu' => -14.0, 'sd' => 6.0, 'sick' => 0.010, 'perm' => 0.004, 'alpa' => 0.002, 'forget' => 0.02, 'early' => 0.02],
        'sibuk_event' => ['mu' => -6.0, 'sd' => 9.0, 'alpa' => 0.004, 'forget' => 0.05, 'event_w' => 3.0],
        'sering_terlambat' => ['mu' => 10.0, 'sd' => 14.0, 'alpa' => 0.008],
        'mudah_sakit' => ['sick' => 0.030, 'event_w' => 0.7],
        'lupa_pulang' => ['forget' => 0.15],
        'menurun' => [],
        'baru' => ['mu' => 8.0, 'sd' => 12.0, 'alpa' => 0.006, 'forget' => 0.06, 'event_w' => 0.5],
        'cuti_terencana' => ['leave_blocks' => 3],
        'alpa_sporadis' => ['alpa' => 0.03],
        'pulang_awal' => ['early' => 0.20, 'event_w' => 0.5],
    ];

    /** Jendela cuti tahunan terencana: [tanggal mulai, panjang maksimal dalam hari kerja]. */
    private const LEAVE_WINDOWS = [
        ['2025-12-29', 3], ['2026-03-25', 3], ['2026-05-04', 4], ['2026-06-22', 5], ['2026-08-18', 4], ['2026-10-05', 5],
    ];

    /** Bulan musim hujan (sakit dan keterlambatan lebih tinggi). */
    private const RAINY_MONTHS = [11, 12, 1, 2, 3];

    private const NEW_HIRE_JOIN = '2026-03-02';

    /** @var array<int, array{date: string, dow: int, working: bool, month: int}> */
    private array $days = [];

    /** @var array<string, int> tanggal => indeks pada $days */
    private array $dayIndex = [];

    /** @var array<string, true> */
    private array $holidaySet;

    public function __construct(private int $seed = self::SEED, private string $start = '2025-12-01', private string $end = '2026-11-30')
    {
        $this->holidaySet = OfficialHolidays::dateSet();
        $date = CarbonImmutable::parse($this->start);
        $last = CarbonImmutable::parse($this->end);
        while ($date->lte($last)) {
            $key = $date->format('Y-m-d');
            $dow = $date->dayOfWeekIso;
            $this->dayIndex[$key] = count($this->days);
            $this->days[] = ['date' => $key, 'dow' => $dow, 'working' => $dow <= 5 && ! isset($this->holidaySet[$key]), 'month' => (int) $date->format('n')];
            $date = $date->addDay();
        }
    }

    /**
     * @return array{employees: array, attendances: array, leaves: array, schedules: array, events: array, holidays: array}
     */
    public function generate(): array
    {
        $employees = $this->buildEmployees();

        $absence = [];
        $blocked = [];
        $leaves = [];
        foreach ($employees as $employee) {
            [$statusByDate, $leaveGroups] = $this->absenceCalendar($employee);
            $absence[$employee['index']] = $statusByDate;
            $leaves[$employee['index']] = $leaveGroups;
            $blocked[$employee['index']] = $this->unavailableDates($statusByDate, $leaveGroups);
        }

        [$events, $crewByEmployee, $schedules, $postNight] = $this->buildEvents($employees, $blocked);

        $attendances = [];
        foreach ($employees as $employee) {
            foreach ($this->dailyRows($employee, $leaves[$employee['index']], $absence[$employee['index']], $crewByEmployee[$employee['index']] ?? [], $postNight[$employee['index']] ?? [], $schedules) as $row) {
                $attendances[] = $row;
            }
        }
        usort($attendances, fn (array $a, array $b): int => [$a['employee'], $a['date']] <=> [$b['employee'], $b['date']]);

        $leaveList = [];
        foreach ($leaves as $groups) {
            foreach ($groups as $group) {
                $leaveList[] = $group;
            }
        }

        $holidays = array_values(array_filter(OfficialHolidays::all(), fn (array $holiday): bool => isset($this->dayIndex[$holiday['date']])));

        return [
            'employees' => $employees,
            'attendances' => $attendances,
            'leaves' => $leaveList,
            'schedules' => array_values(array_map(fn (array $schedule): array => $schedule, $schedules)),
            'events' => $events,
            'holidays' => $holidays,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildEmployees(): array
    {
        $employees = [];
        $index = 0;
        foreach (self::ROSTER as [$behavior, $workType, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $index++;
                $rng = SeededRandom::stream($this->seed, 0, $index);
                $params = array_merge(self::DEFAULTS, self::BEHAVIORS[$behavior]);
                $params['mu'] += $rng->uniform(-3.0, 3.0);
                $params['sd'] *= $rng->uniform(0.85, 1.15);
                foreach (['sick', 'perm', 'alpa', 'forget', 'early', 'event_w'] as $key) {
                    $params[$key] *= $rng->uniform(0.85, 1.15);
                }
                $isNew = $behavior === 'baru';
                $employees[] = [
                    'index' => $index,
                    'number' => sprintf('SIM-%03d', $index),
                    'name' => sprintf('Karyawan Simulasi %02d', $index),
                    'username' => sprintf('sim%02d', $index),
                    'email' => sprintf('sim%02d@simulasi.test', $index),
                    'behavior' => $behavior,
                    'work_type' => $workType,
                    'department' => $workType === 'field' ? 'Produksi Foto dan Video' : 'Editing dan Administrasi',
                    'position' => $workType === 'field' ? ($index % 2 === 0 ? 'Fotografer' : 'Videografer') : ($index % 2 === 0 ? 'Editor' : 'Admin'),
                    'employee_type' => $isNew ? 'contract' : 'permanent',
                    'join_date' => $isNew ? self::NEW_HIRE_JOIN : CarbonImmutable::parse('2024-03-01')->addDays(($index - 1) * 21)->format('Y-m-d'),
                    'params' => $params,
                ];
            }
        }

        return $employees;
    }

    private function isWorking(string $date): bool
    {
        return isset($this->dayIndex[$date]) && $this->days[$this->dayIndex[$date]]['working'];
    }

    /**
     * Kalender absen satu karyawan: cuti tahunan terencana, sakit berkelompok, izin, dan alpa.
     *
     * @return array{0: array<string, string>, 1: array<int, array<string, mixed>>} status per tanggal (leave|sick|permission|alpa) dan pengajuan
     */
    private function absenceCalendar(array $employee): array
    {
        $rng = SeededRandom::stream($this->seed, 1, $employee['index']);
        $p = $employee['params'];
        $join = $employee['join_date'];
        $status = [];

        // 1. Cuti tahunan terencana (maksimal kuota per tahun kalender).
        $annualByYear = [];
        foreach ($this->plannedLeaveStarts($employee, $rng) as [$startDate, $length]) {
            $given = 0;
            for ($i = $this->dayIndex[$startDate] ?? null; $i !== null && $i < count($this->days) && $given < $length; $i++) {
                $day = $this->days[$i];
                if (! $day['working'] || $day['date'] < $join) {
                    continue;
                }
                $year = substr($day['date'], 0, 4);
                if (isset($status[$day['date']]) || ($annualByYear[$year] ?? 0) >= self::ANNUAL_QUOTA) {
                    continue;
                }
                $status[$day['date']] = 'leave';
                $annualByYear[$year] = ($annualByYear[$year] ?? 0) + 1;
                $given++;
            }
        }

        // 2. Sakit berkelompok, izin, dan alpa pada hari kerja lain.
        $sickRemaining = 0;
        foreach ($this->days as $day) {
            if (! $day['working'] || $day['date'] < $join || isset($status[$day['date']])) {
                continue;
            }
            $rainy = in_array($day['month'], self::RAINY_MONTHS, true);
            if ($sickRemaining > 0) {
                $status[$day['date']] = 'sick';
                $sickRemaining--;

                continue;
            }
            if ($rng->chance($p['sick'] * ($rainy ? 1.4 : 0.8))) {
                $status[$day['date']] = 'sick';
                $sickRemaining = (int) $rng->weighted([0 => 0.55, 1 => 0.30, 2 => 0.15]);

                continue;
            }
            if ($rng->chance($p['perm'])) {
                $status[$day['date']] = 'permission';

                continue;
            }
            if ($rng->chance($p['alpa'] * $this->alpaMultiplier($employee, $day['date']))) {
                $status[$day['date']] = 'alpa';
            }
        }
        ksort($status);

        return [$status, $this->groupLeaves($employee, $status)];
    }

    /**
     * @return array<int, array{0: string, 1: int}>
     */
    private function plannedLeaveStarts(array $employee, SeededRandom $rng): array
    {
        $starts = [];
        $windows = self::LEAVE_WINDOWS;
        if ($employee['params']['leave_blocks'] > 0) {
            $count = $employee['params']['leave_blocks'] + $rng->between(0, 1);
            $keys = $rng->weightedSample(array_fill(0, count($windows), 1.0), $count);
            foreach ($keys as $key) {
                [$date, $max] = $windows[$key];
                $starts[] = [$date, $rng->between(2, $max)];
            }

            return $starts;
        }
        if ($rng->chance(0.55)) {
            $pool = array_values(array_filter($this->days, fn (array $day): bool => $day['working'] && $day['date'] >= $employee['join_date'] && $day['date'] <= '2026-11-20'));
            $starts[] = [$rng->pick($pool)['date'], $rng->between(1, 3)];
        }

        return $starts;
    }

    private function alpaMultiplier(array $employee, string $date): float
    {
        return match ($employee['behavior']) {
            'menurun' => $this->ramp($date),
            'baru' => 1.0 + $this->newHireDecay($employee, $date),
            default => 1.0,
        };
    }

    /** Naik dari 1 (Des 2025) ke 3,5 (Nov 2026). */
    private function ramp(string $date): float
    {
        return 1.0 + 2.5 * $this->monthsElapsed($date) / 11;
    }

    private function monthsElapsed(string $date): int
    {
        return ((int) substr($date, 0, 4) - 2025) * 12 + (int) substr($date, 5, 2) - 12;
    }

    /** 1 pada hari bergabung, turun linear ke 0 dalam 90 hari. */
    private function newHireDecay(array $employee, string $date): float
    {
        $days = CarbonImmutable::parse($employee['join_date'])->diffInDays(CarbonImmutable::parse($date), false);

        return max(0.0, 1.0 - max(0, $days) / 90);
    }

    /**
     * Kelompokkan hari cuti, sakit, dan izin berurutan menjadi pengajuan; selisih hanya akhir pekan atau libur tetap satu kelompok.
     *
     * @param  array<string, string>  $status
     * @return array<int, array<string, mixed>>
     */
    private function groupLeaves(array $employee, array $status): array
    {
        $typeMap = ['leave' => 'annual_leave', 'sick' => 'sick_leave', 'permission' => 'permission'];
        $groups = [];
        $current = null;
        foreach ($status as $date => $kind) {
            if ($kind === 'alpa') {
                continue;
            }
            $type = $typeMap[$kind];
            if ($current !== null && $current['type'] === $type && $this->onlyNonWorkingBetween($current['end'], $date)) {
                $current['end'] = $date;
                $current['working_dates'][] = $date;

                continue;
            }
            if ($current !== null) {
                $groups[] = $current;
            }
            $current = ['employee' => $employee['index'], 'type' => $type, 'start' => $date, 'end' => $date, 'working_dates' => [$date]];
        }
        if ($current !== null) {
            $groups[] = $current;
        }

        foreach ($groups as &$group) {
            $group['reason'] = match ($group['type']) {
                'annual_leave' => 'Cuti tahunan (simulasi)',
                'sick_leave' => 'Sakit (simulasi)',
                default => 'Izin keperluan pribadi (simulasi)',
            };
            $group['total_days'] = count($group['working_dates']);
        }
        unset($group);

        return $groups;
    }

    private function onlyNonWorkingBetween(string $from, string $to): bool
    {
        for ($i = ($this->dayIndex[$from] ?? -1) + 1; $i < ($this->dayIndex[$to] ?? 0); $i++) {
            if ($this->days[$i]['working']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tanggal kalender yang tidak bisa dipakai karyawan untuk event: rentang cuti, alpa.
     *
     * @return array<string, true>
     */
    private function unavailableDates(array $statusByDate, array $leaveGroups): array
    {
        $blocked = [];
        foreach ($statusByDate as $date => $kind) {
            if ($kind === 'alpa') {
                $blocked[$date] = true;
            }
        }
        foreach ($leaveGroups as $group) {
            foreach ($this->calendarRange($group['start'], $group['end']) as $date) {
                $blocked[$date] = true;
            }
        }

        return $blocked;
    }

    /**
     * @return array<int, string>
     */
    private function calendarRange(string $from, string $to): array
    {
        $dates = [];
        for ($i = $this->dayIndex[$from]; $i <= $this->dayIndex[$to]; $i++) {
            $dates[] = $this->days[$i]['date'];
        }

        return $dates;
    }

    /**
     * Kalender event perusahaan dan kru. Event akhir pekan, event malam hari kerja, dan sekitar 9 event lewat tengah malam setahun.
     *
     * @param  array<int, array<string, mixed>>  $employees
     * @param  array<int, array<string, true>>  $blocked
     * @return array{0: array, 1: array<int, array<string, array>>, 2: array, 3: array<int, array<string, string>>}
     */
    private function buildEvents(array $employees, array $blocked): array
    {
        $rng = SeededRandom::stream($this->seed, 2, 0);
        $skeletons = [];
        foreach ($this->days as $day) {
            $weekend = $day['dow'] >= 6;
            if (isset($this->holidaySet[$day['date']])) {
                continue;
            }
            $probability = $day['dow'] === 6 ? 0.45 : ($day['dow'] === 7 ? 0.30 : 0.11);
            if (! $rng->chance($probability)) {
                continue;
            }
            $kind = $weekend ? ($rng->chance(0.40) ? 'siang' : 'malam') : 'malam';
            $skeletons[] = ['date' => $day['date'], 'weekend' => $weekend, 'kind' => $kind];
        }

        $nightIndexes = array_keys(array_filter($skeletons, fn (array $event): bool => $event['kind'] === 'malam'));
        foreach ($rng->weightedSample(array_fill_keys($nightIndexes, 1.0), 9) as $key) {
            $skeletons[$key]['kind'] = 'dini_hari';
        }

        foreach ($skeletons as $key => $event) {
            [$call, $end] = match ($event['kind']) {
                'siang' => [$rng->between(420, 540), $rng->between(810, 1080)],
                'malam' => $event['weekend'] ? [$rng->between(720, 960), $rng->between(1230, 1430)] : [self::SHIFT_START, $rng->between(1140, 1420)],
                default => [$rng->between(780, 1080), 1440 + $rng->between(30, 210)],
            };
            $skeletons[$key]['call'] = $call;
            $skeletons[$key]['end'] = $end;
            $skeletons[$key]['crew'] = [];
        }

        $weights = [];
        foreach ($employees as $employee) {
            if ($employee['work_type'] === 'field') {
                $weights[$employee['index']] = $employee['params']['event_w'];
            }
        }
        $joinByEmployee = array_column($employees, 'join_date', 'index');

        $crewByEmployee = [];
        $schedules = [];
        $postNight = [];
        foreach ($skeletons as $key => $event) {
            $date = $event['date'];
            $available = array_filter($weights, fn (float $weight, int $index): bool => $joinByEmployee[$index] <= $date && ! isset($blocked[$index][$date]), ARRAY_FILTER_USE_BOTH);
            $size = $event['weekend'] ? $rng->between(3, 6) : $rng->between(2, 4);
            $crew = $rng->weightedSample($available, min($size, count($available)));
            sort($crew);
            $skeletons[$key]['crew'] = $crew;
            foreach ($crew as $index) {
                $crewByEmployee[$index][$date] = $skeletons[$key];
                $blocked[$index][$date] = true;
            }

            if ($event['kind'] !== 'dini_hari') {
                continue;
            }
            $next = CarbonImmutable::parse($date)->addDay()->format('Y-m-d');
            if (! $this->isWorking($next)) {
                continue;
            }
            foreach ($crew as $index) {
                if (isset($blocked[$index][$next])) {
                    continue;
                }
                $roll = $rng->float();
                if ($roll < 0.35) {
                    $schedules[$index.'|'.$next] = ['employee' => $index, 'date' => $next, 'is_day_off' => true, 'note' => 'Libur pengganti setelah event dini hari (simulasi)'];
                    $blocked[$index][$next] = true;
                } elseif ($roll < 0.80) {
                    $postNight[$index][$next] = 'late';
                }
            }
        }

        return [$skeletons, $crewByEmployee, $schedules, $postNight];
    }

    /**
     * @param  array<int, array<string, mixed>>  $leaveGroups
     * @param  array<string, string>  $statusByDate
     * @param  array<string, array<string, mixed>>  $crewDays
     * @param  array<string, string>  $postNight
     * @param  array<string, array<string, mixed>>  $schedules
     * @return array<int, array<string, mixed>>
     */
    private function dailyRows(array $employee, array $leaveGroups, array $statusByDate, array $crewDays, array $postNight, array $schedules): array
    {
        $rng = SeededRandom::stream($this->seed, 3, $employee['index']);
        $p = $employee['params'];
        $index = $employee['index'];
        $rows = [];

        $leaveRows = [];
        foreach ($leaveGroups as $group) {
            $kind = ['annual_leave' => 'leave', 'sick_leave' => 'sick', 'permission' => 'permission'][$group['type']];
            foreach ($this->calendarRange($group['start'], $group['end']) as $date) {
                $leaveRows[$date] = true;
                $rows[] = $this->row($index, $date, $kind, null, null);
            }
        }

        foreach ($this->days as $day) {
            $date = $day['date'];
            if ($date < $employee['join_date'] || isset($leaveRows[$date]) || ($statusByDate[$date] ?? null) === 'alpa' || isset($schedules[$index.'|'.$date])) {
                continue;
            }

            if (isset($crewDays[$date])) {
                $event = $crewDays[$date];
                $arrival = $event['weekend']
                    ? $this->clamp(self::roundInt($event['call'] + $rng->normal(0, 6)), $event['call'] - 20, $event['call'] + 20)
                    : $this->arrival($employee, $day, $rng, $postNight[$date] ?? null);
                $departure = $this->clamp(self::roundInt($event['end'] + $rng->normal(12, 7)), $event['end'], $event['end'] + 45);
                $rows[] = $this->row($index, $date, null, $arrival, $rng->chance(0.03) ? null : $departure);

                continue;
            }

            if (! $day['working']) {
                // Lembur akhir pekan karyawan kantor di luar event: sangat jarang.
                if ($employee['work_type'] === 'office' && $day['dow'] >= 6 && ! isset($this->holidaySet[$date]) && $rng->chance(0.008)) {
                    $rows[] = $this->row($index, $date, null, 540 + $rng->between(0, 60), 870 + $rng->between(0, 180));
                }

                continue;
            }

            $arrival = $this->arrival($employee, $day, $rng, $postNight[$date] ?? null);
            $field = $employee['work_type'] === 'field';
            $forget = $p['forget'] * ($field ? 1.2 : 1.0) * ($employee['behavior'] === 'menurun' ? $this->ramp($date) : 1.0);

            if ($rng->chance(min($forget, 0.6))) {
                $corrected = $rng->chance(0.30);
                $rows[] = $this->row($index, $date, null, $arrival, $corrected ? self::SHIFT_END + $rng->between(0, 15) : null, $corrected ? 'Dikoreksi HRD (simulasi)' : null);

                continue;
            }
            if ($rng->chance($p['early'] * ($field ? 1.2 : 1.0))) {
                $departure = max($arrival + 240, self::SHIFT_END - $rng->between(20, 120));
            } elseif ($rng->chance($employee['behavior'] === 'sibuk_event' ? 0.10 : ($field ? 0.06 : 0.04))) {
                $departure = self::SHIFT_END + $rng->between(35, 180);
            } else {
                $departure = self::SHIFT_END + $this->clamp(self::roundInt($rng->normal(4, 6)), -8, 25);
            }
            $rows[] = $this->row($index, $date, null, $arrival, max($departure, $arrival + 30));
        }

        return $rows;
    }

    /** Menit kedatangan sejak tengah malam pada hari kerja biasa. */
    private function arrival(array $employee, array $day, SeededRandom $rng, ?string $postNight): int
    {
        $p = $employee['params'];
        $mu = $p['mu'] + ($day['dow'] === 1 ? 4 : 0) + (in_array($day['month'], self::RAINY_MONTHS, true) ? 3 : 0);
        if ($employee['behavior'] === 'menurun') {
            $mu += 18 * $this->monthsElapsed($day['date']) / 11;
        } elseif ($employee['behavior'] === 'baru') {
            $mu += 12 * $this->newHireDecay($employee, $day['date']);
        }
        if ($postNight === 'late') {
            $mu += max(30.0, $rng->normal(100, 45));
        }

        return $this->clamp(self::SHIFT_START + self::roundInt($rng->normal($mu, $p['sd'])), 375, 705);
    }

    /**
     * Satu baris absensi. $arrival dan $departure dalam menit sejak tengah malam tanggal itu (departure boleh lebih dari 1440).
     *
     * @return array<string, mixed>
     */
    private function row(int $employee, string $date, ?string $leaveStatus, ?int $arrival, ?int $departure, ?string $noteOut = null): array
    {
        if ($leaveStatus !== null) {
            return ['employee' => $employee, 'date' => $date, 'status' => $leaveStatus, 'check_in' => null, 'check_out' => null, 'late_minutes' => 0, 'early_leave_minutes' => 0, 'total_work_minutes' => 0, 'note_out' => null];
        }
        $late = max(0, $arrival - (self::SHIFT_START + self::TOLERANCE));
        $early = ($departure !== null && $departure < self::SHIFT_END) ? self::SHIFT_END - $departure : 0;

        return [
            'employee' => $employee,
            'date' => $date,
            'status' => $late > 0 ? 'late' : 'present',
            'check_in' => $this->stamp($date, $arrival),
            'check_out' => $departure === null ? null : $this->stamp($date, $departure),
            'late_minutes' => $late,
            'early_leave_minutes' => $early,
            'total_work_minutes' => $departure === null ? 0 : max(0, $departure - $arrival),
            'note_out' => $noteOut,
        ];
    }

    private function stamp(string $date, int $minutes): string
    {
        return CarbonImmutable::parse($date)->addMinutes($minutes)->format('Y-m-d H:i:s');
    }

    private function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    private static function roundInt(float $value): int
    {
        return (int) round($value);
    }
}
