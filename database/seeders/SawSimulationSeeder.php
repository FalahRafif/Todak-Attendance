<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Database\Seeders\Simulation\AttendanceSimulator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mengisi 30 karyawan SINTETIS dengan data absensi 12 bulan (1 Des 2025 - 30 Nov 2026) sebagai bahan contoh penilaian SAW.
 * Semua data dibangkitkan oleh {@see AttendanceSimulator} (berbenih tetap), bukan hasil pengukuran pada perusahaan nyata.
 *
 * - Karyawan diberi nomor SIM-001..SIM-030 dan email simNN@simulasi.test; menjalankan ulang menghapus lalu mengisi ulang
 *   hanya baris itu (idempoten). Data lain tidak diubah, kecuali menambah master yang belum ada (departemen, jabatan,
 *   shift simulasi, dan hari libur nasional yang belum tercatat).
 * - Satu kantor: semua karyawan memakai satu lokasi kerja, yaitu lokasi bawaan (is_default) yang sudah ada di database;
 *   bila belum ada, dibuat "Kantor Simulasi". Cuti bersama tidak didaftarkan sebagai libur (hanya libur nasional).
 * - Jangan jalankan pada database yang dipakai sungguhan tanpa izin pemilik. Ditolak pada lingkungan production.
 *
 *   php artisan db:seed --class=Database\\Seeders\\SawSimulationSeeder
 */
class SawSimulationSeeder extends Seeder
{
    public const HOLIDAY_MARK = 'Sumber: lampiran SKB 3 Menteri (data simulasi SAW)';

    public const SHIFT_NAME = 'Simulasi 08.00-17.00 (Senin-Jumat)';

    public const LOCATION_NAME = 'Kantor Simulasi';

    private const CHUNK = 500;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('SawSimulationSeeder menolak berjalan pada lingkungan production.');
        }

        $data = (new AttendanceSimulator())->generate();

        DB::transaction(function () use ($data): void {
            $this->purge();

            $now = now();
            $refs = $this->references();
            $roleId = $this->roleId('Employee', $now);
            $shiftId = $this->shiftId($now);
            $locationId = $this->locationId($now);
            $departmentIds = $this->departmentIds($data['employees'], $now);
            $positionIds = $this->positionIds($data['employees'], $departmentIds, $now);
            $this->ensureHolidays($data['holidays'], $now);

            $password = Hash::make(Str::random(40)); // tidak ada yang perlu login sebagai karyawan simulasi
            $employeeIds = [];
            foreach ($data['employees'] as $employee) {
                $userId = DB::table('users')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'name' => $employee['name'],
                    'username' => $employee['username'],
                    'email' => $employee['email'],
                    'email_verified_at' => $now,
                    'password' => $password,
                    'role_id' => $roleId,
                    'delete_status' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $employeeIds[$employee['index']] = DB::table('employees')->insertGetId([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $userId,
                    'employee_number' => $employee['number'],
                    'full_name' => $employee['name'],
                    'employee_type_id' => $refs['EMPLOYEE_TYPE'][$employee['employee_type']],
                    'department_id' => $departmentIds[$employee['department']],
                    'position_id' => $positionIds[$employee['position']],
                    'work_location_id' => $locationId,
                    'shift_id' => $shiftId,
                    'join_date' => $employee['join_date'],
                    'is_active' => true,
                    'delete_status' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $this->insertAttendances($data['attendances'], $employeeIds, $shiftId, $locationId, $refs, $now);
            $this->insertLeaves($data['leaves'], $employeeIds, $refs, $now);
            $this->insertLeaveBalances($data['leaves'], $employeeIds, $refs['LEAVE_TYPE']['annual_leave'], $now);
            $this->insertSchedules($data['schedules'], $employeeIds, $now);
        });
    }

    /** Hapus karyawan simulasi (beserta absensi, pengajuan, saldo, jadwal, dan hasil SAW lewat cascade), akun, dan libur bertanda. */
    public function purge(): void
    {
        DB::table('employees')->where('employee_number', 'like', 'SIM-%')->delete();
        DB::table('users')->where('email', 'like', 'sim%@simulasi.test')->delete();
        DB::table('holidays')->where('description', self::HOLIDAY_MARK)->delete();
    }

    /**
     * @return array<string, array<string, int>> group_id => [description => id]
     */
    private function references(): array
    {
        $refs = [];
        foreach (DB::table('references')->whereIn('group_id', ['EMPLOYEE_TYPE', 'ATTENDANCE_STATUS', 'LEAVE_TYPE', 'APPROVAL_STATUS', 'WORK_MODE'])->where('delete_status', false)->get(['id', 'group_id', 'description']) as $row) {
            $refs[$row->group_id][$row->description] = (int) $row->id;
        }
        foreach (['EMPLOYEE_TYPE' => ['permanent', 'contract'], 'ATTENDANCE_STATUS' => ['present', 'late', 'leave', 'sick', 'permission'], 'LEAVE_TYPE' => ['annual_leave', 'sick_leave', 'permission'], 'APPROVAL_STATUS' => ['approved']] as $group => $needed) {
            foreach ($needed as $description) {
                if (! isset($refs[$group][$description])) {
                    throw new RuntimeException("Referensi {$group}/{$description} belum ada; jalankan migrasi dulu.");
                }
            }
        }

        return $refs;
    }

    private function roleId(string $name, $now): int
    {
        $id = DB::table('roles')->where('name', $name)->where('delete_status', false)->value('id');

        return (int) ($id ?? DB::table('roles')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => $name, 'delete_status' => false, 'created_at' => $now, 'updated_at' => $now]));
    }

    private function shiftId($now): int
    {
        $id = DB::table('shifts')->where('name', self::SHIFT_NAME)->where('delete_status', false)->value('id');

        return (int) ($id ?? DB::table('shifts')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => self::SHIFT_NAME,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'check_in_start_time' => '06:00:00',
            'check_in_end_time' => '12:00:00',
            'check_out_start_time' => '12:00:00',
            'check_out_end_time' => '23:59:00',
            'late_tolerance_minutes' => AttendanceSimulator::TOLERANCE,
            'is_overnight' => false,
            'is_active' => true,
            'applicable_days' => 'weekday',
            'delete_status' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    private function locationId($now): int
    {
        $id = DB::table('work_locations')->where('delete_status', false)->where('is_active', true)->where('is_default', true)->orderBy('id')->value('id')
            ?? DB::table('work_locations')->where('name', self::LOCATION_NAME)->where('delete_status', false)->value('id');

        return (int) ($id ?? DB::table('work_locations')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'name' => self::LOCATION_NAME,
            'address' => 'Lokasi fiktif untuk data simulasi',
            'latitude' => -6.2000000,
            'longitude' => 106.8166660,
            'radius_meter' => 100,
            'is_default' => false,
            'is_active' => true,
            'delete_status' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]));
    }

    /**
     * @param  array<int, array<string, mixed>>  $employees
     * @return array<string, int>
     */
    private function departmentIds(array $employees, $now): array
    {
        $ids = [];
        foreach (array_unique(array_column($employees, 'department')) as $name) {
            $id = DB::table('departments')->where('name', $name)->where('delete_status', false)->value('id');
            $ids[$name] = (int) ($id ?? DB::table('departments')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => $name, 'delete_status' => false, 'created_at' => $now, 'updated_at' => $now]));
        }

        return $ids;
    }

    /**
     * @param  array<int, array<string, mixed>>  $employees
     * @param  array<string, int>  $departmentIds
     * @return array<string, int>
     */
    private function positionIds(array $employees, array $departmentIds, $now): array
    {
        $ids = [];
        foreach ($employees as $employee) {
            $name = $employee['position'];
            if (isset($ids[$name])) {
                continue;
            }
            $id = DB::table('positions')->where('name', $name)->where('delete_status', false)->value('id');
            $ids[$name] = (int) ($id ?? DB::table('positions')->insertGetId(['uuid' => (string) Str::uuid(), 'name' => $name, 'department_id' => $departmentIds[$employee['department']], 'delete_status' => false, 'created_at' => $now, 'updated_at' => $now]));
        }

        return $ids;
    }

    /**
     * Tambah libur nasional yang belum tercatat pada tanggalnya. Cuti bersama tidak didaftarkan; karyawan libur pada hari itu
     * hanya bila mengajukan cuti.
     *
     * @param  array<int, array{date: string, name: string, type: string}>  $holidays
     */
    private function ensureHolidays(array $holidays, $now): void
    {
        $existing = DB::table('holidays')->where('delete_status', false)->pluck('holiday_date')->map(fn ($date): string => substr((string) $date, 0, 10))->flip()->all();
        foreach ($holidays as $holiday) {
            if (isset($existing[$holiday['date']])) {
                continue;
            }
            DB::table('holidays')->insert([
                'uuid' => (string) Str::uuid(),
                'name' => $holiday['name'],
                'holiday_date' => $holiday['date'],
                'description' => self::HOLIDAY_MARK,
                'is_national_holiday' => $holiday['type'] === 'national',
                'is_company_holiday' => false,
                'delete_status' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $existing[$holiday['date']] = 0;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $attendances
     * @param  array<int, int>  $employeeIds
     * @param  array<string, array<string, int>>  $refs
     */
    private function insertAttendances(array $attendances, array $employeeIds, int $shiftId, int $locationId, array $refs, $now): void
    {
        $statusIds = $refs['ATTENDANCE_STATUS'];
        $officeMode = $refs['WORK_MODE']['office'] ?? null;
        $rows = [];
        foreach ($attendances as $attendance) {
            $hasIn = $attendance['check_in'] !== null;
            $rows[] = [
                'uuid' => (string) Str::uuid(),
                'employee_id' => $employeeIds[$attendance['employee']],
                'shift_id' => $shiftId,
                'work_location_id' => $locationId,
                'attendance_date' => $attendance['date'],
                'check_in_at' => $attendance['check_in'],
                'check_in_work_mode_id' => $hasIn ? $officeMode : null,
                'check_out_at' => $attendance['check_out'],
                'check_out_work_mode_id' => $attendance['check_out'] !== null ? $officeMode : null,
                'check_out_note' => $attendance['note_out'],
                'total_work_minutes' => $attendance['total_work_minutes'],
                'late_minutes' => $attendance['late_minutes'],
                'early_leave_minutes' => $attendance['early_leave_minutes'],
                'status_id' => $statusIds[$attendance['status']],
                'is_need_approval' => false,
                'delete_status' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($rows) >= self::CHUNK) {
                DB::table('attendances')->insert($rows);
                $rows = [];
            }
        }
        if ($rows !== []) {
            DB::table('attendances')->insert($rows);
        }
    }

    /**
     * Pengajuan cuti/sakit/izin (disetujui) beserta rinciannya per tanggal kalender. total_days berisi hari kerja agar kuota
     * cuti 12 hari konsisten (portal aplikasi menghitung hari kalender; SAW tidak memakai kolom ini).
     *
     * @param  array<int, array<string, mixed>>  $leaves
     * @param  array<int, int>  $employeeIds
     * @param  array<string, array<string, int>>  $refs
     */
    private function insertLeaves(array $leaves, array $employeeIds, array $refs, $now): void
    {
        $attendanceIds = [];
        foreach (DB::table('attendances')->whereIn('employee_id', array_values($employeeIds))->get(['id', 'employee_id', 'attendance_date']) as $row) {
            $attendanceIds[$row->employee_id.'|'.substr((string) $row->attendance_date, 0, 10)] = (int) $row->id;
        }

        $details = [];
        foreach ($leaves as $leave) {
            $employeeId = $employeeIds[$leave['employee']];
            $createdAt = $leave['type'] === 'annual_leave' ? CarbonImmutable::parse($leave['start'])->subDays(3)->setTime(9, 0) : CarbonImmutable::parse($leave['start'])->setTime(7, 30);
            $leaveRequestId = DB::table('leave_requests')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'employee_id' => $employeeId,
                'leave_type_id' => $refs['LEAVE_TYPE'][$leave['type']],
                'start_date' => $leave['start'],
                'end_date' => $leave['end'],
                'total_days' => $leave['total_days'],
                'reason' => $leave['reason'],
                'status_id' => $refs['APPROVAL_STATUS']['approved'],
                'approved_at' => $createdAt->addHours(3),
                'approval_note' => 'Disetujui (data simulasi)',
                'delete_status' => false,
                'created_at' => $createdAt,
                'updated_at' => $createdAt->addHours(3),
            ]);
            for ($date = CarbonImmutable::parse($leave['start']); $date->lte(CarbonImmutable::parse($leave['end'])); $date = $date->addDay()) {
                $key = $date->format('Y-m-d');
                $details[] = [
                    'uuid' => (string) Str::uuid(),
                    'leave_request_id' => $leaveRequestId,
                    'leave_date' => $key,
                    'attendance_id' => $attendanceIds[$employeeId.'|'.$key] ?? null,
                    'delete_status' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($details, self::CHUNK) as $chunk) {
            DB::table('leave_request_details')->insert($chunk);
        }
    }

    /**
     * Saldo cuti tahunan per karyawan per tahun kalender yang dicakup data (2025: hanya Desember; 2026).
     *
     * @param  array<int, array<string, mixed>>  $leaves
     * @param  array<int, int>  $employeeIds
     */
    private function insertLeaveBalances(array $leaves, array $employeeIds, int $annualLeaveTypeId, $now): void
    {
        $used = [];
        foreach ($leaves as $leave) {
            if ($leave['type'] !== 'annual_leave') {
                continue;
            }
            foreach ($leave['working_dates'] as $date) {
                $key = $leave['employee'].'|'.substr($date, 0, 4);
                $used[$key] = ($used[$key] ?? 0) + 1;
            }
        }

        $rows = [];
        foreach ($employeeIds as $index => $employeeId) {
            foreach ([2025, 2026] as $year) {
                $taken = min(AttendanceSimulator::ANNUAL_QUOTA, $used[$index.'|'.$year] ?? 0);
                $rows[] = [
                    'uuid' => (string) Str::uuid(),
                    'employee_id' => $employeeId,
                    'leave_type_id' => $annualLeaveTypeId,
                    'year' => $year,
                    'total_quota' => AttendanceSimulator::ANNUAL_QUOTA,
                    'used_quota' => $taken,
                    'remaining_quota' => AttendanceSimulator::ANNUAL_QUOTA - $taken,
                    'delete_status' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('leave_balances')->insert($rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $schedules
     * @param  array<int, int>  $employeeIds
     */
    private function insertSchedules(array $schedules, array $employeeIds, $now): void
    {
        $rows = [];
        foreach ($schedules as $schedule) {
            $rows[] = [
                'uuid' => (string) Str::uuid(),
                'employee_id' => $employeeIds[$schedule['employee']],
                'shift_id' => null,
                'schedule_date' => $schedule['date'],
                'is_day_off' => $schedule['is_day_off'],
                'note' => $schedule['note'],
                'delete_status' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table('employee_schedules')->insert($rows);
        }
    }
}
