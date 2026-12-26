<?php

namespace App\Services\Hrd;

use App\Models\Approval;
use App\Models\Attendance;
use App\Models\AttendanceCorrectionRequest;
use App\Models\AttendanceLog;
use App\Models\AttendanceMonthlySummary;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestDetail;
use App\Models\Position;
use App\Models\Reference;
use App\Models\SawRun;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\WorkLocation;
use App\Services\ActivityLogService;
use App\Support\DateRange;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HrdService
{
    public function dashboardData(Request $request): array
    {
        // bawaan hari ini; antrean persetujuan dan peringkat SAW tidak ikut periode
        $range = DateRange::fromRequest($request, DateRange::DAY);

        return [
            'title' => 'Dashboard HRD',
            'range' => $range,
            'totalEmployees' => Employee::query()->visibleToViewer()->where('is_active', true)->count(),
            'attendanceCount' => $this->inRange(Attendance::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer()), $range)->count(),
            'lateAttendances' => $this->inRange(Attendance::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer()), $range)->where('late_minutes', '>', 0)->count(),
            'outsideRadiusAttendances' => $this->inRange($this->outsideRadiusQuery(), $range)->count(),
            'pendingLeaves' => LeaveRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->where('status_id', $this->approvalStatusId('pending'))->count(),
            'pendingCorrections' => AttendanceCorrectionRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->where('status_id', $this->approvalStatusId('pending'))->count(),
            'recentAttendances' => $this->inRange($this->attendanceBaseQuery(), $range)->latest('attendance_date')->limit(8)->get(),
            'latestSawRun' => $latestRun = $this->latestMonthlySawRun(),
            'topDiscipline' => $latestRun?->results()->with('employee.department')->orderBy('rank_no')->limit(5)->get() ?? collect(),
        ];
    }

    private function inRange($query, DateRange $range)
    {
        return $query->whereDate('attendance_date', '>=', $range->start)->whereDate('attendance_date', '<=', $range->end);
    }

    /**
     * Hasil penghitungan peringkat kedisiplinan bulanan terbaru (bulan paling akhir yang sudah dihitung dan memuat
     * hasil). Hitungan bulan berjalan yang belum punya data absensi tidak berisi karyawan, jadi dilewati agar kartu
     * di dasbor tidak kosong.
     */
    private function latestMonthlySawRun(): ?SawRun
    {
        return SawRun::query()->where('period_type', SawRun::PERIOD_MONTHLY)->where('delete_status', false)
            ->whereHas('results')->orderByDesc('year')->orderByDesc('month')->first();
    }

    public function attendancePageData(Request $request, string $title, $query = null, bool $paginate = true): array
    {
        $query ??= $this->attendanceBaseQuery();
        $date = $this->filterDate($request);
        $query->whereDate('attendance_date', $date);
        $this->applyAttendanceFilters($query, $request);

        return [
            'title' => $title,
            'items' => $paginate ? $query->latest('attendance_date')->paginate(15)->withQueryString() : $query->latest('attendance_date')->get(),
            'date' => $date,
            'employees' => Employee::query()->visibleToViewer()->where('is_active', true)->orderBy('full_name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'workLocations' => WorkLocation::query()->orderBy('name')->get(),
            'positions' => Position::query()->orderBy('name')->get(),
            'shifts' => Shift::query()->orderBy('name')->get(),
            'statuses' => Reference::query()->whereIn('description', ['present', 'late', 'leave', 'sick', 'permission'])->orderBy('description')->get(),
            'workModes' => Reference::query()->where('group_id', 'WORK_MODE')->orderBy('description')->get(),
        ];
    }

    public function attendanceMapData(Request $request): array
    {
        $date = $this->filterDate($request);
        $query = $this->attendanceBaseQuery()->with(['employee.department', 'employee.position', 'workLocation', 'shift', 'status', 'checkInPhoto', 'checkOutPhoto'])->whereDate('attendance_date', $date);
        $this->applyAttendanceFilters($query, $request);
        $items = $query->orderBy('check_in_at')->get();
        $offices = WorkLocation::query()->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('name')->get()->map(fn (WorkLocation $location): array => [
            'id' => $location->id,
            'name' => $location->name,
            'lat' => (float) $location->latitude,
            'lng' => (float) $location->longitude,
            'radius' => (int) ($location->radius_meter ?? 100),
        ])->values();
        $points = $items->flatMap(function (Attendance $attendance): array {
            $rows = [];
            if ($attendance->check_in_latitude !== null && $attendance->check_in_longitude !== null) {
                $rows[] = $this->attendanceMapPoint($attendance, 'check_in');
            }
            if ($attendance->check_out_latitude !== null && $attendance->check_out_longitude !== null) {
                $rows[] = $this->attendanceMapPoint($attendance, 'check_out');
            }

            return $rows;
        })->values();

        return [
            'title' => 'Peta Absensi',
            'date' => $date,
            'items' => $items,
            'offices' => $offices,
            'points' => $points,
            'employees' => Employee::query()->visibleToViewer()->where('is_active', true)->orderBy('full_name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'workLocations' => WorkLocation::query()->orderBy('name')->get(),
            'shifts' => Shift::query()->orderBy('name')->get(),
        ];
    }

    public function attendanceDetailData(int $id): array
    {
        $item = $this->attendanceBaseQuery()->with(['logs', 'checkInPhoto', 'checkOutPhoto', 'checkInWorkMode', 'checkOutWorkMode'])->findOrFail($id);
        $attachmentSecurityService = app(\App\Services\AttachmentSecurityService::class);

        return ['title' => 'Detail Absensi', 'item' => $item, 'checkInPhotoUrl' => $attachmentSecurityService->generateTemporaryPreviewUrl($item->checkInPhoto), 'checkOutPhotoUrl' => $attachmentSecurityService->generateTemporaryPreviewUrl($item->checkOutPhoto)];
    }

    public function reviewOutsideRadius(int $id, string $session, string $decision, ?string $note): void
    {
        if (! in_array($session, ['check_in', 'check_out'], true)) {
            throw new RuntimeException('Sesi review tidak valid.');
        }
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Keputusan review tidak valid.');
        }

        $attendance = Attendance::query()->with('employee')->findOrFail($id);

        $isOutside = $session === 'check_in'
            ? ($attendance->check_in_is_inside_radius === false)
            : ($attendance->check_out_is_inside_radius === false);

        if (! $isOutside) {
            throw new RuntimeException('Sesi ini tidak dalam status outside radius.');
        }

        $statusId = $this->approvalStatusId($decision);
        $prefix = $session;
        $updateData = [
            "{$prefix}_review_status_id" => $statusId,
            "{$prefix}_reviewed_by" => auth()->id(),
            "{$prefix}_reviewed_at" => now(),
            "{$prefix}_review_note" => $note,
            'updated_by' => auth()->id(),
        ];

        $oldReviewStatus = $attendance->{"{$prefix}_review_status_id"};
        $attendance->update($updateData);

        $stillNeedsReview = $this->attendanceStillNeedsReview($attendance->fresh());
        if (! $stillNeedsReview) {
            $attendance->update(['is_need_approval' => false]);
        }

        $this->recordApproval('outside_radius_attendance', $attendance->id, $attendance->employee?->user_id, (int) $statusId, $note);
        app(ActivityLogService::class)->log('attendance', "{$decision}_outside_radius_{$session}", "HRD {$decision} outside radius ({$session})", null, ['attendance_id' => $attendance->id, 'session' => $session, 'status_id' => $statusId, 'previous_status_id' => $oldReviewStatus]);
    }

    private function attendanceStillNeedsReview(Attendance $attendance): bool
    {
        $checkInOutside = $attendance->check_in_at !== null && $attendance->check_in_is_inside_radius === false;
        $checkOutOutside = $attendance->check_out_at !== null && $attendance->check_out_is_inside_radius === false;

        $checkInPending = $checkInOutside && $attendance->check_in_review_status_id === null;
        $checkOutPending = $checkOutOutside && $attendance->check_out_review_status_id === null;

        return $checkInPending || $checkOutPending;
    }

    public function leaveRequestListData(Request $request): array
    {
        $range = DateRange::fromRequest($request);
        $query = LeaveRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'leaveType', 'status']);
        $query->when($request->filled('status_id'), fn ($q) => $q->where('status_id', $request->integer('status_id')))
            ->when($request->filled('leave_type_id'), fn ($q) => $q->where('leave_type_id', $request->integer('leave_type_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('department_id', $request->integer('department_id'))))
            ->when($range->start !== null, fn ($q) => $q->whereDate('end_date', '>=', $range->start)->whereDate('start_date', '<=', $range->end))
            ->when($request->filled('keyword'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('full_name', 'like', '%'.$request->input('keyword').'%')));

        return ['title' => 'Pengajuan Izin/Cuti', 'range' => $range, 'items' => $query->latest('created_at')->paginate(15)->withQueryString(), 'statuses' => Reference::query()->whereIn('description', ['pending', 'approved', 'rejected', 'cancelled'])->orderBy('description')->get(), 'leaveTypes' => Reference::query()->whereIn('description', ['annual_leave', 'sick_leave', 'permission'])->get(), 'departments' => Department::query()->orderBy('name')->get()];
    }

    public function leaveRequestDetailData(int $id): array
    {
        $item = LeaveRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'leaveType', 'status', 'details', 'attachment'])->findOrFail($id);

        return ['title' => 'Detail Pengajuan Izin/Cuti', 'item' => $item, 'attachmentUrl' => app(\App\Services\AttachmentSecurityService::class)->generateTemporaryPreviewUrl($item->attachment)];
    }

    public function approveLeaveRequest(int $id, ?string $note): void
    {
        DB::transaction(function () use ($id, $note): void {
            $leaveRequest = LeaveRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['leaveType', 'employee'])->lockForUpdate()->findOrFail($id);
            if ($leaveRequest->status_id !== $this->approvalStatusId('pending')) {
                throw new \RuntimeException('Hanya pengajuan pending yang bisa disetujui.');
            }
            $this->ensureNoOverlappingApprovedLeave($leaveRequest);
            if ($leaveRequest->leaveType?->description === 'annual_leave') {
                $this->ensureAndReduceLeaveBalanceLocked($leaveRequest);
            }
            $approvedStatusId = $this->approvalStatusId('approved');
            $leaveRequest->update(['status_id' => $approvedStatusId, 'approved_by' => auth()->id(), 'approved_at' => now(), 'approval_note' => $note, 'updated_by' => auth()->id()]);
            $this->recordApproval('leave_request', $leaveRequest->id, $leaveRequest->employee?->user_id, (int) $approvedStatusId, $note);
            app(ActivityLogService::class)->log('leave_request', 'approve', 'HRD approve leave request', null, ['leave_request_id' => $leaveRequest->id, 'status_id' => $approvedStatusId]);
            $this->syncLeaveAttendances($leaveRequest);
        });
    }

    public function rejectLeaveRequest(int $id, string $reason): void
    {
        $leaveRequest = LeaveRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with('employee')->findOrFail($id);
        if ($leaveRequest->status_id !== $this->approvalStatusId('pending')) {
            throw new \RuntimeException('Hanya pengajuan pending yang bisa ditolak.');
        }
        $rejectedStatusId = $this->approvalStatusId('rejected');
        $leaveRequest->update(['status_id' => $rejectedStatusId, 'approved_by' => auth()->id(), 'approved_at' => now(), 'rejected_reason' => $reason, 'updated_by' => auth()->id()]);
        $this->recordApproval('leave_request', $leaveRequest->id, $leaveRequest->employee?->user_id, (int) $rejectedStatusId, $reason);
        app(ActivityLogService::class)->log('leave_request', 'reject', 'HRD reject leave request', null, ['leave_request_id' => $leaveRequest->id, 'status_id' => $rejectedStatusId]);
    }

    public function correctionListData(Request $request): array
    {
        $range = DateRange::fromRequest($request);
        $query = AttendanceCorrectionRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'attendance', 'status']);
        $query->when($request->filled('status_id'), fn ($q) => $q->where('status_id', $request->integer('status_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('department_id', $request->integer('department_id'))))
            ->when($range->start !== null, fn ($q) => $q->whereDate('correction_date', '>=', $range->start)->whereDate('correction_date', '<=', $range->end))
            ->when($request->filled('keyword'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('full_name', 'like', '%'.$request->input('keyword').'%')));

        return ['title' => 'Koreksi Absensi', 'range' => $range, 'items' => $query->latest('created_at')->paginate(15)->withQueryString(), 'statuses' => Reference::query()->whereIn('description', ['pending', 'approved', 'rejected', 'cancelled'])->orderBy('description')->get(), 'departments' => Department::query()->orderBy('name')->get()];
    }

    public function correctionDetailData(int $id): array
    {
        $item = AttendanceCorrectionRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'attendance', 'status', 'attachment'])->findOrFail($id);

        return ['title' => 'Detail Koreksi Absensi', 'item' => $item, 'attachmentUrl' => app(\App\Services\AttachmentSecurityService::class)->generateTemporaryPreviewUrl($item->attachment)];
    }

    public function approveCorrection(int $id, ?string $note): void
    {
        DB::transaction(function () use ($id, $note): void {
            $correction = AttendanceCorrectionRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with('employee')->lockForUpdate()->findOrFail($id);
            if ($correction->status_id !== $this->approvalStatusId('pending')) {
                throw new \RuntimeException('Hanya koreksi pending yang bisa disetujui.');
            }
            $attendance = Attendance::query()->with('shift')->firstOrCreate(['employee_id' => $correction->employee_id, 'attendance_date' => $correction->correction_date], ['uuid' => (string) Str::uuid(), 'shift_id' => $correction->employee?->shift_id, 'work_location_id' => $correction->employee?->work_location_id, 'status_id' => $this->attendanceStatusId('present'), 'created_by' => auth()->id()]);
            $checkInAt = $correction->requested_check_in_at ?? $attendance->check_in_at;
            $checkOutAt = $correction->requested_check_out_at ?? $attendance->check_out_at;

            $attendance->update(array_merge(['check_in_at' => $checkInAt, 'check_out_at' => $checkOutAt, 'status_id' => $this->attendanceStatusId('present'), 'updated_by' => auth()->id()], $this->correctedAttendanceMetrics($attendance->refresh(), $checkInAt, $checkOutAt)));
            AttendanceLog::query()->create(['uuid' => (string) Str::uuid(), 'attendance_id' => $attendance->id, 'employee_id' => $correction->employee_id, 'action_type_id' => $this->attendanceActionTypeId('update_by_hrd'), 'action_at' => now(), 'note' => $note ?? $correction->reason, 'source' => 'hrd', 'created_by' => auth()->id()]);
            $approvedStatusId = $this->approvalStatusId('approved');
            $correction->update(['attendance_id' => $attendance->id, 'status_id' => $approvedStatusId, 'approved_by' => auth()->id(), 'approved_at' => now(), 'approval_note' => $note, 'updated_by' => auth()->id()]);
            $this->recordApproval('attendance_correction', $correction->id, $correction->employee?->user_id, (int) $approvedStatusId, $note);
            app(ActivityLogService::class)->log('attendance_correction', 'approve', 'HRD approve attendance correction', null, ['attendance_correction_request_id' => $correction->id, 'attendance_id' => $attendance->id, 'status_id' => $approvedStatusId]);
        });
    }

    public function rejectCorrection(int $id, string $reason): void
    {
        $correction = AttendanceCorrectionRequest::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with('employee')->findOrFail($id);
        if ($correction->status_id !== $this->approvalStatusId('pending')) {
            throw new \RuntimeException('Hanya koreksi pending yang bisa ditolak.');
        }
        $rejectedStatusId = $this->approvalStatusId('rejected');
        $correction->update(['status_id' => $rejectedStatusId, 'approved_by' => auth()->id(), 'approved_at' => now(), 'rejected_reason' => $reason, 'updated_by' => auth()->id()]);
        $this->recordApproval('attendance_correction', $correction->id, $correction->employee?->user_id, (int) $rejectedStatusId, $reason);
        app(ActivityLogService::class)->log('attendance_correction', 'reject', 'HRD reject attendance correction', null, ['attendance_correction_request_id' => $correction->id, 'status_id' => $rejectedStatusId]);
    }

    public function scheduleListData(Request $request): array
    {
        $query = EmployeeSchedule::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'shift']);
        $query->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('month'), function ($q) use ($request): void {
                $month = Carbon::parse($request->input('month'));
                $q->whereYear('schedule_date', $month->year)->whereMonth('schedule_date', $month->month);
            });

        return ['title' => 'Jadwal Karyawan', 'items' => $query->latest('schedule_date')->paginate(15)->withQueryString(), 'employees' => Employee::query()->visibleToViewer()->where('is_active', true)->orderBy('full_name')->get(), 'departments' => Department::query()->orderBy('name')->get(), 'shifts' => Shift::query()->orderBy('name')->get()];
    }

    public function saveEmployeeSchedule(array $payload): void
    {
        $schedule = EmployeeSchedule::query()->updateOrCreate(['employee_id' => $payload['employee_id'], 'schedule_date' => $payload['schedule_date']], ['shift_id' => ($payload['is_day_off'] ?? false) ? null : ($payload['shift_id'] ?? null), 'is_day_off' => (bool) ($payload['is_day_off'] ?? false), 'note' => $payload['note'] ?? null, 'updated_by' => auth()->id(), 'created_by' => auth()->id()]);
        app(ActivityLogService::class)->log('employee_schedule', 'save', 'HRD save employee schedule', null, ['employee_schedule_id' => $schedule->id, 'employee_id' => $schedule->employee_id, 'schedule_date' => $schedule->schedule_date?->format('Y-m-d')]);
    }

    public function deleteEmployeeSchedule(int $id): void
    {
        $schedule = EmployeeSchedule::query()->findOrFail($id);
        $old = $schedule->only(['employee_id', 'shift_id', 'schedule_date', 'is_day_off', 'note']);
        $schedule->delete();
        app(ActivityLogService::class)->log('employee_schedule', 'delete', 'HRD delete employee schedule', $old, ['employee_schedule_id' => $id]);
    }

    public function leaveBalanceListData(Request $request): array
    {
        $year = (int) $request->input('year', now()->year);
        $query = LeaveBalance::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'leaveType'])->where('year', $year);
        $query->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('keyword'), fn ($q) => $q->whereHas('employee', fn ($eq) => $eq->where('full_name', 'like', '%'.$request->input('keyword').'%')));

        return ['title' => 'Saldo Cuti', 'items' => $query->latest('id')->paginate(15)->withQueryString(), 'departments' => Department::query()->orderBy('name')->get(), 'year' => $year, 'defaultQuota' => $this->annualLeaveQuota()];
    }

    public function adjustLeaveBalance(int $id, array $payload): void
    {
        $balance = LeaveBalance::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->findOrFail($id);
        $additional = (int) ($payload['additional_quota'] ?? 0);
        if ($additional === 0 && ! isset($payload['total_quota'])) {
            return;
        }
        DB::transaction(function () use ($balance, $additional, $payload): void {
            if (isset($payload['total_quota'])) {
                $newTotal = (int) $payload['total_quota'];
                $balance->total_quota = $newTotal;
                $balance->remaining_quota = max(0, $newTotal - (int) $balance->used_quota);
            } else {
                $balance->total_quota = (int) $balance->total_quota + $additional;
                $balance->remaining_quota = (int) $balance->remaining_quota + $additional;
            }
            $balance->updated_by = auth()->id();
            $balance->save();
        });
    }

    public function activityCalendarData(Request $request): array
    {
        // bawaan tahun berjalan; paling panjang satu tahun karena semua kejadian dimuat sekaligus
        $range = DateRange::fromRequest($request, DateRange::YEAR)->limitedToOneYear();
        $start = $range->start;
        $end = $range->end;
        $leaveDetailEvents = LeaveRequestDetail::query()
            ->with(['leaveRequest.employee.department', 'leaveRequest.leaveType'])
            ->whereHas('leaveRequest.employee')
            ->whereHas('leaveRequest', fn ($query) => $query->where('status_id', $this->approvalStatusId('approved')))
            ->whereDate('leave_date', '>=', $start)
            ->whereDate('leave_date', '<=', $end)
            ->orderBy('leave_date')
            ->get()
            ->toBase()
            ->map(function (LeaveRequestDetail $detail): array {
                $type = $detail->leaveRequest?->leaveType?->description;
                $color = match ($type) {
                    'sick_leave' => '#ef4444',
                    'permission' => '#f59e0b',
                    default => '#8b5cf6',
                };

                return ['id' => 'leave-detail-'.$detail->id, 'title' => ($detail->leaveRequest?->employee?->full_name ?? '-').' - '.friendly_label($type), 'start' => $detail->leave_date?->format('Y-m-d'), 'allDay' => true, 'backgroundColor' => $color, 'borderColor' => $color, 'extendedProps' => ['type' => 'leave', 'employee' => $detail->leaveRequest?->employee?->full_name, 'department' => $detail->leaveRequest?->employee?->department?->name, 'leaveType' => friendly_label($type), 'reason' => $detail->leaveRequest?->reason]];
            });
        $leaveRequestIdsWithDetails = LeaveRequestDetail::query()->pluck('leave_request_id')->unique();
        $leaveRangeEvents = LeaveRequest::query()
            ->with(['employee.department', 'leaveType'])
            ->whereHas('employee', fn ($employee) => $employee->visibleToViewer())
            ->where('status_id', $this->approvalStatusId('approved'))
            ->whereNotIn('id', $leaveRequestIdsWithDetails)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start)
            ->get()
            ->flatMap(function (LeaveRequest $leave): array {
                $events = [];
                $type = $leave->leaveType?->description;
                $color = match ($type) {
                    'sick_leave' => '#ef4444',
                    'permission' => '#f59e0b',
                    default => '#8b5cf6',
                };
                foreach (Carbon::parse($leave->start_date)->daysUntil(Carbon::parse($leave->end_date)) as $date) {
                    $events[] = ['id' => 'leave-'.$leave->id.'-'.$date->format('Ymd'), 'title' => ($leave->employee?->full_name ?? '-').' - '.friendly_label($type), 'start' => $date->format('Y-m-d'), 'allDay' => true, 'backgroundColor' => $color, 'borderColor' => $color, 'extendedProps' => ['type' => 'leave', 'employee' => $leave->employee?->full_name, 'department' => $leave->employee?->department?->name, 'leaveType' => friendly_label($type), 'reason' => $leave->reason]];
                }

                return $events;
            });
        $holidayEvents = Holiday::query()
            ->whereDate('holiday_date', '>=', $start)
            ->whereDate('holiday_date', '<=', $end)
            ->orderBy('holiday_date')
            ->get()
            ->map(fn (Holiday $holiday): array => ['id' => 'holiday-'.$holiday->id, 'title' => $holiday->name, 'start' => $holiday->holiday_date?->format('Y-m-d'), 'allDay' => true, 'backgroundColor' => '#0f4c81', 'borderColor' => '#0f4c81', 'extendedProps' => ['type' => 'holiday', 'employee' => null, 'department' => null, 'leaveType' => 'Libur', 'reason' => $holiday->description ?? null]]);

        return ['title' => 'Activity Calendar', 'range' => $range, 'startDate' => $start, 'endDate' => $end, 'events' => $leaveDetailEvents->merge($leaveRangeEvents)->merge($this->recordedAbsenceEvents($start, $end))->merge($holidayEvents)->values()];
    }

    /**
     * Cuti, sakit, dan izin yang hanya tercatat di absensi (mis. hasil impor fingerprint) tanpa pengajuan.
     * Tanggal yang sudah punya pengajuan disetujui dilewati agar tidak tampil dua kali.
     */
    private function recordedAbsenceEvents(Carbon $start, Carbon $end)
    {
        $colors = ['leave' => '#8b5cf6', 'sick' => '#ef4444', 'permission' => '#f59e0b'];
        $approved = LeaveRequest::query()->selectRaw('1')
            ->whereColumn('leave_requests.employee_id', 'attendances.employee_id')
            ->whereColumn('leave_requests.start_date', '<=', 'attendances.attendance_date')
            ->whereColumn('leave_requests.end_date', '>=', 'attendances.attendance_date')
            ->where('status_id', $this->approvalStatusId('approved'));

        return Attendance::query()
            ->with(['employee.department', 'status'])
            ->whereHas('employee', fn ($employee) => $employee->visibleToViewer())
            ->whereHas('status', fn ($query) => $query->whereIn('description', array_keys($colors)))
            ->whereDate('attendance_date', '>=', $start)
            ->whereDate('attendance_date', '<=', $end)
            ->whereNotExists($approved)
            ->orderBy('attendance_date')
            ->get()
            ->toBase()
            ->map(function (Attendance $item) use ($colors): array {
                $type = $item->status->description;

                return ['id' => 'absence-'.$item->id, 'title' => ($item->employee?->full_name ?? '-').' - '.friendly_label($type), 'start' => $item->attendance_date?->format('Y-m-d'), 'allDay' => true, 'backgroundColor' => $colors[$type], 'borderColor' => $colors[$type], 'extendedProps' => ['type' => 'leave', 'employee' => $item->employee?->full_name, 'department' => $item->employee?->department?->name, 'leaveType' => friendly_label($type), 'reason' => null]];
            });
    }

    public function monthlyReportData(Request $request): array
    {
        $range = DateRange::fromRequest($request, DateRange::MONTH);

        return ['title' => 'Laporan Absensi Bulanan', 'range' => $range, 'items' => $this->monthlySummaryQuery($request, $range)->paginate(15)->withQueryString(), 'departments' => Department::query()->orderBy('name')->get()];
    }

    /**
     * Rekap bulan yang berpotongan dengan rentang tanggal; bulan dibandingkan sebagai tahun*100+bulan.
     */
    private function monthlySummaryQuery(Request $request, DateRange $range)
    {
        $from = $range->start->year * 100 + $range->start->month;
        $to = $range->end->year * 100 + $range->end->month;

        return AttendanceMonthlySummary::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'employee.position'])
            ->whereRaw('year * 100 + month between ? and ?', [$from, $to])
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('keyword'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('full_name', 'like', '%'.$request->input('keyword').'%')->orWhere('employee_number', 'like', '%'.$request->input('keyword').'%')));
    }

    public function generateMonthlyReport(array $payload): void
    {
        Employee::query()->nonDemo()->where('is_active', true)->chunk(100, function ($employees) use ($payload): void {
            foreach ($employees as $employee) {
                $attendances = Attendance::query()->with('status')->where('employee_id', $employee->id)->whereYear('attendance_date', $payload['year'])->whereMonth('attendance_date', $payload['month'])->get();
                $summary = AttendanceMonthlySummary::query()->firstOrNew(['employee_id' => $employee->id, 'year' => $payload['year'], 'month' => $payload['month']]);
                if (! $summary->exists) {
                    $summary->uuid = (string) Str::uuid();
                    $summary->created_by = auth()->id();
                }
                $summary->total_work_days = $attendances->count();
                $summary->total_present = $attendances->whereNotNull('check_in_at')->count();
                $summary->total_late = $attendances->where('late_minutes', '>', 0)->count();
                $summary->total_absent = 0;
                $summary->total_sick = $this->countAttendanceStatus($attendances, 'sick');
                $summary->total_leave = $this->countAttendanceStatus($attendances, 'leave');
                $summary->total_permission = $this->countAttendanceStatus($attendances, 'permission');
                $summary->total_incomplete = $attendances->whereNotNull('check_in_at')->whereNull('check_out_at')->count();
                $summary->total_outside_radius = $attendances->filter(fn (Attendance $attendance): bool => $attendance->check_in_is_inside_radius === false || $attendance->check_out_is_inside_radius === false)->count();
                $summary->total_work_minutes = $attendances->sum('total_work_minutes');
                $summary->total_late_minutes = $attendances->sum('late_minutes');
                $summary->total_early_leave_minutes = $attendances->sum('early_leave_minutes');
                $summary->generated_at = now();
                $summary->updated_by = auth()->id();
                $summary->save();
            }
        });
    }

    /**
     * Hitung ulang rekap untuk setiap bulan dalam rentang yang sudah dimulai; mengembalikan jumlah bulan.
     */
    public function generateMonthlyReportRange(DateRange $range): int
    {
        $months = 0;
        for ($cursor = $range->start->copy()->startOfMonth(); $cursor->lte($range->end) && $cursor->lte(today()); $cursor->addMonth()) {
            $this->generateMonthlyReport(['year' => $cursor->year, 'month' => $cursor->month]);
            $months++;
        }

        return $months;
    }

    public function dailyExportRows(Request $request): array
    {
        return $this->attendancePageData($request, 'Laporan Absensi Harian', null, false)['items']->map(fn (Attendance $item): array => [$item->attendance_date?->format('Y-m-d'), $item->employee?->employee_number, $item->employee?->full_name, $item->employee?->department?->name, $item->employee?->position?->name, $item->workLocation?->name, $item->shift?->name, $item->check_in_at?->format('H:i'), $item->check_out_at?->format('H:i'), friendly_label($item->checkInWorkMode?->description), friendly_label($item->checkOutWorkMode?->description), $item->check_in_is_inside_radius === null ? '-' : ($item->check_in_is_inside_radius ? 'Inside' : 'Outside'), $item->check_out_is_inside_radius === null ? '-' : ($item->check_out_is_inside_radius ? 'Inside' : 'Outside'), $item->late_minutes, $item->early_leave_minutes, $item->total_work_minutes, friendly_label($item->status?->description), $item->is_need_approval ? 'Pending Review' : ($item->approved_at ? 'Reviewed' : '-'), $item->check_in_note, $item->check_out_note])->all();
    }

    public function monthlyExportRows(Request $request): array
    {
        $query = $this->monthlySummaryQuery($request, DateRange::fromRequest($request, DateRange::MONTH));

        return $query->get()->map(fn (AttendanceMonthlySummary $item): array => [$item->year, $item->month, $item->employee?->employee_number, $item->employee?->full_name, $item->employee?->department?->name, $item->employee?->position?->name, $item->total_work_days, $item->total_present, $item->total_late, $item->total_absent, $item->total_sick, $item->total_leave, $item->total_permission, $item->total_incomplete, $item->total_outside_radius, $item->total_work_minutes, $item->total_late_minutes, $item->total_early_leave_minutes])->all();
    }

    public function attendanceBaseQuery()
    {
        return Attendance::query()->whereHas('employee', fn ($employee) => $employee->visibleToViewer())->with(['employee.department', 'employee.position', 'shift', 'workLocation', 'status', 'checkInWorkMode', 'checkOutWorkMode']);
    }

    public function outsideRadiusQuery()
    {
        return $this->attendanceBaseQuery()->where(function ($query): void {
            $query->where('is_need_approval', true)->orWhere('check_in_is_inside_radius', false)->orWhere('check_out_is_inside_radius', false);
        });
    }

    private function attendanceMapPoint(Attendance $attendance, string $type): array
    {
        $isCheckIn = $type === 'check_in';
        $inside = $isCheckIn ? $attendance->check_in_is_inside_radius : $attendance->check_out_is_inside_radius;
        $time = $isCheckIn ? $attendance->check_in_at : $attendance->check_out_at;
        $distance = $isCheckIn ? $attendance->check_in_distance_meter : $attendance->check_out_distance_meter;
        $note = $isCheckIn ? $attendance->check_in_note : $attendance->check_out_note;

        return [
            'attendance_id' => $attendance->id,
            'type' => $type,
            'type_label' => $isCheckIn ? 'Masuk' : 'Pulang',
            'employee_name' => $attendance->employee?->full_name ?? '-',
            'department' => $attendance->employee?->department?->name ?? '-',
            'position' => $attendance->employee?->position?->name ?? '-',
            'work_location_id' => $attendance->work_location_id,
            'work_location' => $attendance->workLocation?->name ?? '-',
            'office_lat' => $attendance->workLocation?->latitude !== null ? (float) $attendance->workLocation->latitude : null,
            'office_lng' => $attendance->workLocation?->longitude !== null ? (float) $attendance->workLocation->longitude : null,
            'lat' => (float) ($isCheckIn ? $attendance->check_in_latitude : $attendance->check_out_latitude),
            'lng' => (float) ($isCheckIn ? $attendance->check_in_longitude : $attendance->check_out_longitude),
            'time' => $time?->format('H:i') ?? '-',
            'distance' => $distance,
            'inside' => $inside,
            'need_approval' => (bool) $attendance->is_need_approval,
            'status' => friendly_label($attendance->status?->description),
            'note' => $note,
            'detail_url' => route('hrd.attendances.show', $attendance->id),
        ];
    }

    private function correctedAttendanceMetrics(Attendance $attendance, ?Carbon $checkInAt, ?Carbon $checkOutAt): array
    {
        $attendance->loadMissing('shift');
        $lateMinutes = 0;
        $totalWorkMinutes = 0;
        $earlyLeaveMinutes = 0;

        if ($checkInAt !== null && $attendance->shift?->start_time !== null) {
            $shiftStart = Carbon::parse($attendance->attendance_date?->format('Y-m-d').' '.$attendance->shift->start_time)->addMinutes((int) ($attendance->shift->late_tolerance_minutes ?? 0));
            $lateMinutes = max(0, $shiftStart->diffInMinutes($checkInAt, false));
        }

        if ($checkInAt !== null && $checkOutAt !== null) {
            $totalWorkMinutes = max(0, $checkInAt->diffInMinutes($checkOutAt, false));
        }

        if ($checkOutAt !== null && $attendance->shift?->end_time !== null) {
            $shiftEnd = Carbon::parse($attendance->attendance_date?->format('Y-m-d').' '.$attendance->shift->end_time);
            if ($attendance->shift->is_overnight && $shiftEnd->lte($checkInAt ?? $shiftEnd)) {
                $shiftEnd->addDay();
            }
            $earlyLeaveMinutes = max(0, $checkOutAt->diffInMinutes($shiftEnd, false));
        }

        return ['late_minutes' => $lateMinutes, 'total_work_minutes' => $totalWorkMinutes, 'early_leave_minutes' => $earlyLeaveMinutes, 'status_id' => $this->attendanceStatusId($lateMinutes > 0 ? 'late' : 'present')];
    }

    private function applyAttendanceFilters($query, Request $request): void
    {
        $query->when($request->filled('employee_id'), fn ($q) => $q->where('employee_id', $request->integer('employee_id')))
            ->when($request->filled('department_id'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('position_id'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('position_id', $request->integer('position_id'))))
            ->when($request->filled('keyword'), fn ($q) => $q->whereHas('employee', fn ($employeeQuery) => $employeeQuery->where('full_name', 'like', '%'.$request->input('keyword').'%')->orWhere('employee_number', 'like', '%'.$request->input('keyword').'%')))
            ->when($request->filled('work_location_id'), fn ($q) => $q->where('work_location_id', $request->integer('work_location_id')))
            ->when($request->filled('shift_id'), fn ($q) => $q->where('shift_id', $request->integer('shift_id')))
            ->when($request->filled('status_id'), fn ($q) => $q->where('status_id', $request->integer('status_id')))
            ->when($request->filled('work_mode_id'), fn ($q) => $q->where(function ($workModeQuery) use ($request): void {
                $workModeQuery->where('check_in_work_mode_id', $request->integer('work_mode_id'))->orWhere('check_out_work_mode_id', $request->integer('work_mode_id'));
            }))
            ->when($request->filled('radius_status'), fn ($q) => $q->where(function ($radiusQuery) use ($request): void {
                if ($request->input('radius_status') === 'inside') {
                    $radiusQuery->where(function ($insideQuery): void {
                        $insideQuery->where('check_in_is_inside_radius', true)->orWhereNull('check_in_is_inside_radius');
                    })->where(function ($insideQuery): void {
                        $insideQuery->where('check_out_is_inside_radius', true)->orWhereNull('check_out_is_inside_radius');
                    });
                }
                if ($request->input('radius_status') === 'outside') {
                    $radiusQuery->where('check_in_is_inside_radius', false)->orWhere('check_out_is_inside_radius', false);
                }
            }))
            ->when($request->filled('review_status'), fn ($q) => match ($request->input('review_status')) {
                'pending' => $q->where('is_need_approval', true),
                'reviewed' => $q->where('is_need_approval', false)->whereNotNull('approved_at'),
                default => $q,
            });
    }

    private function filterDate(Request $request): Carbon
    {
        return Carbon::parse($request->input('date', today()->format('Y-m-d')));
    }

    private function approvalStatusId(string $description): ?int
    {
        return Reference::query()->where('description', $description)->value('id');
    }

    private function attendanceStatusId(string $description): ?int
    {
        return Reference::query()->where('description', $description)->value('id');
    }

    private function attendanceActionTypeId(string $description): ?int
    {
        return Reference::query()->where('description', $description)->value('id');
    }

    private function syncLeaveAttendances(LeaveRequest $leaveRequest): void
    {
        $leaveRequest->loadMissing(['employee', 'leaveType']);
        $status = match ($leaveRequest->leaveType?->description) {
            'sick_leave' => 'sick',
            'permission' => 'permission',
            default => 'leave',
        };
        if ($leaveRequest->employee?->shift_id === null || $leaveRequest->employee?->work_location_id === null) {
            throw new \RuntimeException('Shift dan lokasi kerja karyawan wajib diisi sebelum pengajuan disetujui.');
        }

        foreach (CarbonPeriod::create($leaveRequest->start_date, $leaveRequest->end_date) as $date) {
            $attendance = Attendance::query()->firstOrNew(['employee_id' => $leaveRequest->employee_id, 'attendance_date' => $date->format('Y-m-d')]);
            if (! $attendance->exists) {
                $attendance->uuid = (string) Str::uuid();
                $attendance->shift_id = $leaveRequest->employee->shift_id;
                $attendance->work_location_id = $leaveRequest->employee->work_location_id;
                $attendance->created_by = auth()->id();
            }
            $attendance->status_id = $this->attendanceStatusId($status);
            $attendance->check_in_at = null;
            $attendance->check_out_at = null;
            $attendance->late_minutes = 0;
            $attendance->early_leave_minutes = 0;
            $attendance->total_work_minutes = 0;
            $attendance->is_need_approval = false;
            $attendance->updated_by = auth()->id();
            $attendance->save();
            $detail = LeaveRequestDetail::query()->firstOrNew(['leave_request_id' => $leaveRequest->id, 'leave_date' => $date->format('Y-m-d')]);
            if (! $detail->exists) {
                $detail->uuid = (string) Str::uuid();
                $detail->created_by = auth()->id();
            }
            $detail->attendance_id = $attendance->id;
            $detail->updated_by = auth()->id();
            $detail->save();
        }
    }

    private function ensureNoOverlappingApprovedLeave(LeaveRequest $leaveRequest): void
    {
        $exists = LeaveRequest::query()->where('employee_id', $leaveRequest->employee_id)->whereKeyNot($leaveRequest->id)->where('status_id', $this->approvalStatusId('approved'))->whereDate('start_date', '<=', $leaveRequest->end_date)->whereDate('end_date', '>=', $leaveRequest->start_date)->exists();
        if ($exists) {
            throw new \RuntimeException('Tanggal pengajuan overlap dengan leave approved lain.');
        }
    }

    private function ensureAndReduceLeaveBalanceLocked(LeaveRequest $leaveRequest): void
    {
        $balance = LeaveBalance::query()
            ->where('employee_id', $leaveRequest->employee_id)
            ->where('leave_type_id', $leaveRequest->leave_type_id)
            ->where('year', Carbon::parse($leaveRequest->start_date)->year)
            ->lockForUpdate()
            ->first();
        if ($balance === null) {
            throw new \RuntimeException('Saldo cuti tahunan belum tersedia.');
        }
        if ((int) $balance->remaining_quota < (int) $leaveRequest->total_days) {
            throw new \RuntimeException('Saldo cuti tahunan tidak cukup.');
        }
        $used = (int) $balance->used_quota + (int) $leaveRequest->total_days;
        $balance->update(['used_quota' => $used, 'remaining_quota' => max(0, (int) $balance->total_quota - $used), 'updated_by' => auth()->id()]);
    }

    private function annualLeaveQuota(): int
    {
        return (int) (Setting::query()->where('group_id', 'attendance')->where('code', 'DEFAULT_ANNUAL_LEAVE_QUOTA')->value('value') ?? 12);
    }

    private function recordApproval(string $type, int $id, ?int $requestedBy, int $statusId, ?string $note): void
    {
        Approval::query()->create(['uuid' => (string) Str::uuid(), 'approvable_type' => $type, 'approvable_id' => $id, 'requested_by' => $requestedBy, 'approved_by' => auth()->id(), 'status_id' => $statusId, 'approval_level' => 1, 'note' => $note, 'approved_at' => now(), 'created_by' => auth()->id()]);
    }

    private function countAttendanceStatus($attendances, string $status): int
    {
        return $attendances->filter(fn (Attendance $attendance): bool => $attendance->status?->description === $status)->count();
    }
}
