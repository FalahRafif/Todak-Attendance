<?php

namespace App\Services\Demo;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pembersihan data akun demo (users.is_demo). Hanya menyentuh baris milik karyawan dan akun demo; data karyawan lain
 * tidak diubah. Penghapusan memakai query langsung (hapus permanen) karena data demo tidak perlu disimpan.
 */
class DemoDataService
{
    /** Hapus absensi (dan lognya) hari ini milik satu karyawan demo supaya bisa mencoba absen lagi. */
    public function resetToday(Employee $employee): int
    {
        return DB::transaction(function () use ($employee): int {
            $ids = DB::table('attendances')
                ->where('employee_id', $employee->id)
                ->whereDate('attendance_date', today()->toDateString())
                ->pluck('id')
                ->all();

            if ($ids === []) {
                return 0;
            }

            DB::table('attendance_logs')->whereIn('attendance_id', $ids)->delete();
            DB::table('attendances')->whereIn('id', $ids)->delete();

            return count($ids);
        });
    }

    /**
     * Hapus semua data aktivitas karyawan dan akun demo: absensi, log, pengajuan, saldo cuti, ringkasan, jadwal,
     * persetujuan, log aktivitas, sesi, dan lampiran. Akun dan data karyawannya tetap ada.
     *
     * @return array<string, int> jumlah baris yang dihapus per jenis
     */
    public function purge(): array
    {
        $employeeIds = Employee::query()->demoOnly()->pluck('id')->all();
        $userIds = User::query()->where('is_demo', true)->pluck('id')->all();
        $placeholder = (string) config('demo.placeholder_photo_path');
        $counts = [];
        $files = [];

        DB::transaction(function () use ($employeeIds, $userIds, $placeholder, &$counts, &$files): void {
            $counts['absensi'] = DB::table('attendances')->whereIn('employee_id', $employeeIds)->delete();
            $counts['pengajuan_koreksi'] = DB::table('attendance_correction_requests')->whereIn('employee_id', $employeeIds)->delete();
            $counts['pengajuan_cuti'] = DB::table('leave_requests')->whereIn('employee_id', $employeeIds)->delete();
            $counts['saldo_cuti'] = DB::table('leave_balances')->whereIn('employee_id', $employeeIds)->delete();
            $counts['ringkasan_bulanan'] = DB::table('attendance_monthly_summaries')->whereIn('employee_id', $employeeIds)->delete();
            $counts['jadwal'] = DB::table('employee_schedules')->whereIn('employee_id', $employeeIds)->delete();
            $counts['persetujuan'] = DB::table('approvals')->whereIn('requested_by', $userIds)->delete();
            $counts['log_aktivitas'] = DB::table('activity_logs')->whereIn('user_id', $userIds)->delete();
            $counts['sesi'] = DB::table('sessions')->whereIn('user_id', $userIds)->delete();

            $attachments = DB::table('attachments')->whereIn('created_by', $userIds)->where('path', '!=', $placeholder)->get(['id', 'path']);
            $files = $attachments->pluck('path')->all();
            $counts['lampiran'] = DB::table('attachments')->whereIn('id', $attachments->pluck('id')->all())->delete();
        });

        foreach ($files as $path) {
            foreach (['local', 'public'] as $disk) {
                try {
                    Storage::disk($disk)->delete($path);
                } catch (\Throwable) {
                    // berkas sudah tidak ada atau tidak bisa dihapus; barisnya sudah dihapus
                }
            }
        }

        return $counts;
    }
}
