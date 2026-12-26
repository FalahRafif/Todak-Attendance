<?php

namespace App\Services\Hrd;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Reference;
use App\Models\Shift;
use App\Models\WorkLocation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Daftar hadir satu tanggal yang memuat semua karyawan aktif, termasuk yang belum punya catatan absensi.
 * Menu Monitoring Absensi lama (belum masuk, belum pulang, terlambat, luar radius) kini berupa saringan pada daftar ini.
 */
class AttendanceRosterService
{
    private const PER_PAGE = 25;

    /** kode saringan => label tombol */
    public const FILTERS = [
        'all' => 'Semua',
        'not_checked_in' => 'Belum absen masuk',
        'incomplete' => 'Belum absen pulang',
        'late' => 'Terlambat',
        'outside_radius' => 'Luar radius',
    ];

    /** kode status => [label, kelas badge] */
    public const STATES = [
        'present' => ['Hadir', 'bg-success'],
        'late' => ['Terlambat', 'bg-danger-transparent text-danger'],
        'missing_out' => ['Belum absen pulang', 'bg-warning text-dark'],
        'missing_in' => ['Belum absen masuk', 'bg-danger'],
        'leave' => ['Cuti', 'bg-info'],
        'sick' => ['Sakit', 'bg-info'],
        'permission' => ['Izin', 'bg-info'],
        'holiday' => ['Hari libur', 'bg-secondary'],
        'day_off' => ['Tidak terjadwal', 'bg-secondary'],
        'upcoming' => ['Belum berjalan', 'bg-secondary'],
    ];

    public function pageData(Request $request, string $title): array
    {
        $date = Carbon::parse($request->input('date') ?: today()->format('Y-m-d'))->startOfDay();
        $all = $this->rows($request, $date);
        $requested = (string) $request->input('filter');
        $filter = array_key_exists($requested, self::FILTERS) ? $requested : 'all';
        $rows = $all->filter(fn (array $row): bool => $this->matches($filter, $row))->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return [
            'title' => $title,
            'date' => $date,
            'filter' => $filter,
            'filterCounts' => collect(array_keys(self::FILTERS))->mapWithKeys(fn (string $key): array => [$key => $all->filter(fn (array $row): bool => $this->matches($key, $row))->count()])->all(),
            'items' => new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'employees' => Employee::query()->visibleToViewer()->where('is_active', true)->orderBy('full_name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'workLocations' => WorkLocation::query()->orderBy('name')->get(),
            'shifts' => Shift::query()->orderBy('name')->get(),
        ];
    }

    private function rows(Request $request, Carbon $date): Collection
    {
        $day = $date->format('Y-m-d');
        $onDate = fn ($query) => $query->whereDate('attendance_date', $day);

        $employees = Employee::query()
            ->visibleToViewer()
            ->with(['department', 'workLocation', 'shift', 'attendances' => fn ($query) => $onDate($query)->with(['status', 'shift', 'workLocation'])])
            // karyawan nonaktif tetap muncul pada tanggal yang punya catatan absensinya
            ->where(fn ($query) => $query->where('is_active', true)->orWhereHas('attendances', $onDate))
            ->when($request->filled('employee_id'), fn ($query) => $query->whereKey($request->integer('employee_id')))
            ->when($request->filled('department_id'), fn ($query) => $query->where('department_id', $request->integer('department_id')))
            ->when($request->filled('position_id'), fn ($query) => $query->where('position_id', $request->integer('position_id')))
            ->when($request->filled('keyword'), fn ($query) => $query->where(fn ($name) => $name->where('full_name', 'like', '%'.$request->input('keyword').'%')->orWhere('employee_number', 'like', '%'.$request->input('keyword').'%')))
            ->when($request->filled('work_location_id'), fn ($query) => $this->whereAssigned($query, 'work_location_id', $request->integer('work_location_id'), $onDate))
            ->when($request->filled('shift_id'), fn ($query) => $this->whereAssigned($query, 'shift_id', $request->integer('shift_id'), $onDate))
            ->orderBy('full_name')
            ->get();

        $isHoliday = Holiday::query()->whereDate('holiday_date', $day)->exists();
        $schedules = EmployeeSchedule::query()->whereDate('schedule_date', $day)->get()->keyBy('employee_id');
        $approvedId = Reference::query()->where('description', 'approved')->value('id');
        $rejectedId = Reference::query()->where('description', 'rejected')->value('id');
        $leaves = LeaveRequest::query()->with('leaveType')->where('status_id', $approvedId)->whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->get()->keyBy('employee_id');

        return $employees->map(function (Employee $employee) use ($date, $isHoliday, $schedules, $leaves, $approvedId, $rejectedId): array {
            $attendance = $employee->attendances->first();

            return [
                'employee' => $employee,
                'attendance' => $attendance,
                'state' => $this->state($employee, $attendance, $leaves->get($employee->id), $schedules->get($employee->id), $date, $isHoliday),
                'review' => $this->reviewState($attendance, $approvedId, $rejectedId),
                'outside' => $this->isOutsideRadius($attendance),
                'location' => $attendance?->workLocation ?? $employee->workLocation,
                'shift' => $attendance?->shift ?? $employee->shift,
            ];
        });
    }

    private function matches(string $filter, array $row): bool
    {
        return match ($filter) {
            'not_checked_in' => $row['state'] === 'missing_in',
            'incomplete' => $row['state'] === 'missing_out',
            'late' => ($row['attendance']?->late_minutes ?? 0) > 0,
            'outside_radius' => $row['outside'],
            default => true,
        };
    }

    /** Pakai lokasi/shift pada catatan absensi; bila belum absen, pakai yang melekat pada karyawan. */
    private function whereAssigned($query, string $column, int $id, Closure $onDate): void
    {
        $query->where(fn ($either) => $either
            ->whereHas('attendances', fn ($attendance) => $onDate($attendance)->where($column, $id))
            ->orWhere(fn ($none) => $none->where($column, $id)->whereDoesntHave('attendances', $onDate)));
    }

    private function state(Employee $employee, ?Attendance $attendance, ?LeaveRequest $leave, ?EmployeeSchedule $schedule, Carbon $date, bool $isHoliday): string
    {
        if ($attendance?->check_in_at !== null) {
            if ($attendance->check_out_at === null) {
                return 'missing_out';
            }

            return $attendance->late_minutes > 0 ? 'late' : 'present';
        }
        $recorded = $attendance?->status?->description;
        if (in_array($recorded, ['leave', 'sick', 'permission'], true)) {
            return $recorded;
        }
        if ($leave !== null) {
            return match ($leave->leaveType?->description) {
                'sick_leave' => 'sick',
                'permission' => 'permission',
                default => 'leave',
            };
        }
        if ($attendance === null) {
            if ($schedule === null && $isHoliday) {
                return 'holiday';
            }
            if (! $this->isScheduled($employee, $date, $schedule)) {
                return 'day_off';
            }
        }

        return $date->isAfter(today()) ? 'upcoming' : 'missing_in';
    }

    private function isScheduled(Employee $employee, Carbon $date, ?EmployeeSchedule $schedule): bool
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

        return $employee->shift?->appliesOn($date) ?? $date->isWeekday();
    }

    /** Sama dengan kriteria menu Diluar Radius lama: perlu persetujuan, atau keluar radius saat masuk/pulang. */
    private function isOutsideRadius(?Attendance $attendance): bool
    {
        return $attendance !== null && ($attendance->is_need_approval || $attendance->check_in_is_inside_radius === false || $attendance->check_out_is_inside_radius === false);
    }

    private function reviewState(?Attendance $attendance, ?int $approvedId, ?int $rejectedId): string
    {
        $statuses = [];
        if ($attendance?->check_in_at !== null && $attendance->check_in_is_inside_radius === false) {
            $statuses[] = $attendance->check_in_review_status_id;
        }
        if ($attendance?->check_out_at !== null && $attendance->check_out_is_inside_radius === false) {
            $statuses[] = $attendance->check_out_review_status_id;
        }
        if ($statuses === []) {
            return 'none';
        }
        if (in_array(null, $statuses, true)) {
            return 'pending';
        }

        return in_array($rejectedId, $statuses, true) ? 'rejected' : 'approved';
    }
}
