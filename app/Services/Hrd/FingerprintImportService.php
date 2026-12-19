<?php

namespace App\Services\Hrd;

use App\Models\Attendance;
use App\Models\AttendanceImport;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\Reference;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Impor absensi dari ekspor dashboard mesin fingerprint (CSV) ke tabel absensi, agar penilaian SAW dapat dihitung
 * dari data lama sebelum aplikasi dipakai.
 *
 * Format masukan (satu baris per karyawan per hari kerja): Tanggal, Nama, Scan Masuk, Scan Pulang, Pengecualian
 * (kolom lain seperti Durasi Kerja, Datang Tepat Waktu, dan Point diabaikan). Tanggal "2 Jan 2026" (bulan Indonesia
 * atau Inggris) atau "2026-01-02"; jam "8:05", "08:05", atau "08:05:00"; kosong ditulis "-".
 *
 * Aturan:
 * - Nama dicocokkan dengan nama lengkap karyawan (tanpa beda huruf besar kecil). Nama yang tidak dikenal ditolak.
 * - Pengecualian: "Libur Nasional" dan libur lain menjadi data hari libur (tanpa baris absensi); "Cuti" dan
 *   "Cuti Bersama" menjadi status cuti; "Sakit" dan "Izin" menjadi status sakit dan izin; "WFH" dan "Dinas Luar"
 *   menjadi mode kerja WFH dan dinas luar. Tanpa pengecualian dan tanpa scan berarti tidak ada baris absensi (alpa).
 * - WFH dinilai seperti hari kantor (terlambat, pulang awal, tidak lengkap; tanpa jam juga berhutang jam); dinas luar tidak dinilai.
 * - Menit terlambat, pulang awal, dan durasi kerja DIHITUNG ULANG dari jam scan dan shift karyawan pada tanggal itu
 *   (jadwal per tanggal didahulukan), bukan disalin dari berkas. Terlambat = masuk pada atau setelah jam masuk +
 *   toleransi, per menit.
 * - Baris absensi yang dicatat aplikasi (bukan hasil impor) tidak ditimpa; hasil impor sebelumnya diperbarui,
 *   sehingga impor ulang tidak menggandakan data.
 * - Cuti hasil impor dihitung sebagai cuti tahunan terpakai; saldo tiap tahun dalam rentang impor dihitung ulang.
 * - Departemen dan posisi karyawan yang kosong diisi nilai bawaan (lihat MasterDataDefaultsService).
 */
class FingerprintImportService
{
    public const SOURCE = 'fingerprint';

    private const REQUIRED_COLUMNS = ['Tanggal', 'Nama', 'Scan Masuk', 'Scan Pulang', 'Pengecualian'];

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'mei' => 5, 'may' => 5, 'jun' => 6, 'jul' => 7, 'agu' => 8, 'agt' => 8, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'des' => 12, 'dec' => 12];

    /** @var array<string, int|null> */
    private array $referenceIds = [];

    /**
     * @return array<string, mixed> ringkasan impor
     */
    public function import(string $path, string $fileName, bool $dryRun = false): array
    {
        $rows = $this->readCsv($path);
        $employees = Employee::query()->with('shift')->get()->keyBy(fn (Employee $employee): string => $this->nameKey($employee->full_name));
        $summary = ['file_name' => $fileName, 'dry_run' => $dryRun, 'rows_total' => count($rows), 'created' => 0, 'updated' => 0, 'skipped' => 0, 'rejected' => 0,
            'by_exception' => [], 'skip_reasons' => [], 'reject_reasons' => [], 'unknown_names' => [], 'holidays_created' => 0, 'employees' => [], 'first_date' => null, 'last_date' => null];

        DB::beginTransaction();
        try {
            $summary['defaults_filled'] = app(MasterDataDefaultsService::class)->fillMissing();
            foreach ($rows as $line => $row) {
                $this->importRow($row, $line, $employees, $summary);
            }
            $summary['leave_balances'] = $this->syncLeaveBalances($summary);
            $summary['employees'] = count($summary['employees']);
            $summary['unknown_names'] = array_values(array_unique($summary['unknown_names']));
            if (! $dryRun) {
                $summary['import_id'] = AttendanceImport::query()->create([
                    'uuid' => (string) Str::uuid(),
                    'file_name' => $fileName,
                    'source' => self::SOURCE,
                    'first_date' => $summary['first_date'],
                    'last_date' => $summary['last_date'],
                    'rows_total' => $summary['rows_total'],
                    'rows_created' => $summary['created'],
                    'rows_updated' => $summary['updated'],
                    'rows_skipped' => $summary['skipped'],
                    'rows_rejected' => $summary['rejected'],
                    'summary' => $summary,
                    'imported_at' => now(),
                    'imported_by' => auth()->id(),
                    'created_by' => auth()->id(),
                ])->id;
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $summary;
    }

    /**
     * @param  array<string, string>  $row
     * @param  \Illuminate\Support\Collection<string, Employee>  $employees
     * @param  array<string, mixed>  $summary
     */
    private function importRow(array $row, int $line, $employees, array &$summary): void
    {
        $date = $this->parseDate($row['Tanggal'] ?? '');
        if ($date === null) {
            $this->reject($summary, 'tanggal tidak terbaca');

            return;
        }
        $summary['first_date'] = min($summary['first_date'] ?? $date->toDateString(), $date->toDateString());
        $summary['last_date'] = max($summary['last_date'] ?? $date->toDateString(), $date->toDateString());

        $exception = trim($row['Pengecualian'] ?? '');
        $exception = in_array($exception, ['', '-'], true) ? '-' : $exception;
        $summary['by_exception'][$exception] = ($summary['by_exception'][$exception] ?? 0) + 1;

        if (stripos($exception, 'libur') !== false) {
            $this->ensureHoliday($date, $exception, $summary);
            $this->skip($summary, 'hari libur');

            return;
        }

        $employee = $employees->get($this->nameKey($row['Nama'] ?? ''));
        if ($employee === null) {
            $summary['unknown_names'][] = trim($row['Nama'] ?? '');
            $this->reject($summary, 'nama karyawan tidak dikenal');

            return;
        }
        $summary['employees'][$employee->id] = true;

        $checkIn = $this->parseTime($row['Scan Masuk'] ?? '');
        $checkOut = $this->parseTime($row['Scan Pulang'] ?? '');
        if ($checkIn === false || $checkOut === false) {
            $this->reject($summary, 'jam scan tidak terbaca');

            return;
        }

        $status = null;
        $mode = null;
        $normalized = strtolower($exception);
        if ($normalized === '-') {
            if ($checkIn === null && $checkOut === null) {
                $this->skip($summary, 'tanpa scan dan tanpa keterangan (alpa)');

                return;
            }
            $mode = 'office';
        } elseif (str_starts_with($normalized, 'cuti')) {
            $status = 'leave';
        } elseif ($normalized === 'sakit') {
            $status = 'sick';
        } elseif ($normalized === 'izin') {
            $status = 'permission';
        } elseif ($normalized === 'wfh') {
            $mode = 'wfh';
        } elseif ($normalized === 'dinas luar') {
            $mode = 'business_trip';
        } else {
            $this->reject($summary, 'pengecualian tidak dikenal: '.$exception);

            return;
        }

        $shift = $this->shiftFor($employee, $date);
        if ($shift === null) {
            $this->reject($summary, 'karyawan tanpa shift');

            return;
        }

        $existing = Attendance::query()->where('employee_id', $employee->id)->whereDate('attendance_date', $date->toDateString())->first();
        if ($existing !== null && $existing->source !== self::SOURCE) {
            $this->skip($summary, 'sudah ada absensi dari aplikasi (tidak ditimpa)');

            return;
        }

        $values = $this->attendanceValues($employee, $shift, $date, $status, $mode, $status === null ? $checkIn : null, $status === null ? $checkOut : null, $exception);
        if ($existing !== null) {
            $existing->update($values);
            $summary['updated']++;
        } else {
            Attendance::query()->create(['uuid' => (string) Str::uuid(), 'employee_id' => $employee->id, 'attendance_date' => $date->toDateString()] + $values);
            $summary['created']++;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function attendanceValues(Employee $employee, Shift $shift, Carbon $date, ?string $status, ?string $mode, ?string $checkIn, ?string $checkOut, string $exception): array
    {
        $day = $date->toDateString();
        $in = $checkIn === null ? null : Carbon::parse($day.' '.$checkIn);
        $out = $checkOut === null ? null : Carbon::parse($day.' '.$checkOut);
        if ($in !== null && $out !== null && $out->lt($in)) {
            $out->addDay();
        }

        $late = 0;
        $early = 0;
        $total = 0;
        if ($status === null) {
            $limit = Carbon::parse($day.' '.$shift->start_time)->addMinutes((int) $shift->late_tolerance_minutes);
            $assessed = ! in_array($mode, SawService::OFFSITE_WORK_MODES, true);
            $isLate = $in !== null && $assessed && $in->gte($limit);
            $late = $isLate ? intdiv($in->getTimestamp() - $limit->getTimestamp(), 60) : 0;
            if ($out !== null) {
                $end = Carbon::parse($day.' '.$shift->end_time);
                if ($shift->is_overnight && $end->lte(Carbon::parse($day.' '.$shift->start_time))) {
                    $end->addDay();
                }
                $early = $assessed ? max(0, intdiv($end->getTimestamp() - $out->getTimestamp(), 60)) : 0;
            }
            $total = $in !== null && $out !== null ? intdiv($out->getTimestamp() - $in->getTimestamp(), 60) : 0;
            $status = $in === null && $out !== null && $assessed ? 'incomplete' : ($isLate ? 'late' : 'present');
        }
        $modeId = $mode === null ? null : $this->referenceId('WORK_MODE', $mode);
        $note = 'Impor fingerprint'.($exception !== '-' ? ': '.$exception : '');

        return [
            'shift_id' => $shift->id,
            'work_location_id' => $employee->work_location_id,
            'check_in_at' => $in,
            'check_out_at' => $out,
            'check_in_work_mode_id' => $in !== null || ($mode !== null && $mode !== 'office') ? $modeId : null,
            'check_out_work_mode_id' => $out !== null ? $modeId : null,
            'check_in_note' => $in !== null || $status !== null ? $note : null,
            'check_out_note' => $out !== null ? $note : null,
            'late_minutes' => $late,
            'early_leave_minutes' => $early,
            'total_work_minutes' => $total,
            'status_id' => $this->referenceId('ATTENDANCE_STATUS', $status),
            'is_need_approval' => false,
            'source' => self::SOURCE,
        ];
    }

    /**
     * Cuti hasil impor dihitung sebagai cuti tahunan terpakai, jadi saldo setiap tahun dalam rentang impor dihitung ulang.
     *
     * @param  array<string, mixed>  $summary
     * @return array<int, array<string, int|string>>
     */
    private function syncLeaveBalances(array $summary): array
    {
        if ($summary['first_date'] === null) {
            return [];
        }
        $results = [];
        for ($year = (int) substr($summary['first_date'], 0, 4); $year <= (int) substr($summary['last_date'], 0, 4); $year++) {
            $results[$year] = app(LeaveBalanceService::class)->sync($year);
        }

        return $results;
    }

    private function shiftFor(Employee $employee, Carbon $date): ?Shift
    {
        $schedule = EmployeeSchedule::query()->with('shift')->where('employee_id', $employee->id)->whereDate('schedule_date', $date->toDateString())->first();

        return $schedule?->shift ?? $employee->shift;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function ensureHoliday(Carbon $date, string $exception, array &$summary): void
    {
        if (Holiday::query()->whereDate('holiday_date', $date->toDateString())->exists()) {
            return;
        }
        $national = stripos($exception, 'nasional') !== false;
        Holiday::query()->create([
            'uuid' => (string) Str::uuid(),
            'name' => $exception.' (impor fingerprint)',
            'holiday_date' => $date->toDateString(),
            'is_national_holiday' => $national,
            'is_company_holiday' => ! $national,
        ]);
        $summary['holidays_created']++;
    }

    /**
     * @return array<int, array<string, string>> baris data dengan nomor baris berkas sebagai kunci
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Berkas tidak dapat dibaca.');
        }
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        if ($header === false) {
            fclose($handle);
            throw new RuntimeException('Berkas kosong.');
        }
        $header = array_map(fn ($column): string => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $column)), $header);
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if ($missing !== []) {
            fclose($handle);
            throw new RuntimeException('Kolom wajib tidak ada: '.implode(', ', $missing).'.');
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            $line++;
            if ($values === [null] || $values === ['']) {
                continue;
            }
            $rows[$line] = array_combine($header, array_pad(array_slice($values, 0, count($header)), count($header), ''));
        }
        fclose($handle);

        return $rows;
    }

    private function parseDate(string $value): ?Carbon
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $match)) {
            return checkdate((int) $match[2], (int) $match[3], (int) $match[1]) ? Carbon::create((int) $match[1], (int) $match[2], (int) $match[3])->startOfDay() : null;
        }
        if (preg_match('/^(\d{1,2})\s+([A-Za-z]{3})[A-Za-z]*\s+(\d{4})$/', $value, $match)) {
            $month = self::MONTHS[strtolower($match[2])] ?? null;

            return $month !== null && checkdate($month, (int) $match[1], (int) $match[3]) ? Carbon::create((int) $match[3], $month, (int) $match[1])->startOfDay() : null;
        }

        return null;
    }

    /**
     * @return string|null|false jam "HH:MM:00", null bila kosong, false bila tidak terbaca
     */
    private function parseTime(string $value): string|null|false
    {
        $value = trim($value);
        if ($value === '' || $value === '-') {
            return null;
        }
        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?:[:.](\d{2}))?$/', $value, $match) || (int) $match[1] > 23 || (int) $match[2] > 59) {
            return false;
        }

        return sprintf('%02d:%02d:00', (int) $match[1], (int) $match[2]);
    }

    private function nameKey(?string $name): string
    {
        return Str::lower(preg_replace('/\s+/', ' ', trim((string) $name)));
    }

    private function referenceId(string $group, string $description): ?int
    {
        return $this->referenceIds[$group.'|'.$description] ??= Reference::query()->where('group_id', $group)->where('description', $description)->value('id');
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function skip(array &$summary, string $reason): void
    {
        $summary['skipped']++;
        $summary['skip_reasons'][$reason] = ($summary['skip_reasons'][$reason] ?? 0) + 1;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function reject(array &$summary, string $reason): void
    {
        $summary['rejected']++;
        $summary['reject_reasons'][$reason] = ($summary['reject_reasons'][$reason] ?? 0) + 1;
    }
}
