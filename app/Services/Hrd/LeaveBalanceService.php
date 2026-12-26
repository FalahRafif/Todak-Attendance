<?php

namespace App\Services\Hrd;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\Reference;
use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Saldo cuti tahunan dihitung ulang dari absensi berstatus cuti pada tahun itu, sehingga cuti hasil impor fingerprint
 * ikut terhitung. Kuota (total) tetap; yang dihitung ulang adalah terpakai dan sisa. Karyawan tanpa akun pengguna
 * juga mendapat saldo.
 */
class LeaveBalanceService
{
    /**
     * @return array{year: int, employees: int, created: int, updated: int, used_days: int}
     */
    public function sync(int $year): array
    {
        $result = ['year' => $year, 'employees' => 0, 'created' => 0, 'updated' => 0, 'used_days' => 0];
        $annualLeaveTypeId = Reference::query()->where('group_id', 'LEAVE_TYPE')->where('description', 'annual_leave')->value('id');
        $leaveStatusId = Reference::query()->where('group_id', 'ATTENDANCE_STATUS')->where('description', 'leave')->value('id');
        if ($annualLeaveTypeId === null || $leaveStatusId === null) {
            return $result;
        }
        $quota = $this->annualLeaveQuota();
        $actorId = auth()->id();

        foreach (Employee::query()->nonDemo()->where('is_active', true)->orderBy('id')->get() as $employee) {
            $used = Attendance::query()->where('employee_id', $employee->id)->where('status_id', $leaveStatusId)->whereYear('attendance_date', $year)->count();
            $balance = LeaveBalance::query()->firstOrNew(['employee_id' => $employee->id, 'leave_type_id' => $annualLeaveTypeId, 'year' => $year]);
            $isNew = ! $balance->exists;
            if ($isNew) {
                $balance->uuid = (string) Str::uuid();
                $balance->total_quota = $quota;
                $balance->created_by = $actorId ?? 1;
            }
            $balance->used_quota = $used;
            $balance->remaining_quota = max(0, (int) $balance->total_quota - $used);
            $balance->updated_by = $actorId;
            $balance->save();

            $result['employees']++;
            $result['used_days'] += $used;
            if ($isNew) {
                $result['created']++;
            } elseif ($balance->wasChanged()) {
                $result['updated']++;
            }
        }

        return $result;
    }

    private function annualLeaveQuota(): int
    {
        return (int) (Setting::query()->where('group_id', 'attendance')->where('code', 'DEFAULT_ANNUAL_LEAVE_QUOTA')->value('value') ?? 12);
    }
}
