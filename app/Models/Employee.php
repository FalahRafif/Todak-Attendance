<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid',
    'user_id',
    'employee_number',
    'full_name',
    'phone',
    'gender',
    'employee_type_id',
    'department_id',
    'position_id',
    'work_location_id',
    'shift_id',
    'join_date',
    'end_date',
    'is_active',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class Employee extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected function casts(): array
    {
        return [
            'join_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Karyawan yang bukan akun demo. Dipakai untuk penilaian SAW, ringkasan, dan saldo cuti. */
    public function scopeNonDemo(Builder $query): Builder
    {
        return $query->whereDoesntHave('user', fn (Builder $user) => $user->where('is_demo', true));
    }

    /** Hanya karyawan demo. */
    public function scopeDemoOnly(Builder $query): Builder
    {
        return $query->whereHas('user', fn (Builder $user) => $user->where('is_demo', true));
    }

    /**
     * Karyawan yang boleh dilihat penonton: akun demo melihat semuanya (termasuk karyawan demo lain),
     * akun biasa tidak melihat karyawan demo.
     */
    public function scopeVisibleToViewer(Builder $query, ?User $viewer = null): Builder
    {
        $viewer ??= auth()->user();

        return $viewer instanceof User && $viewer->isDemo() ? $query : $this->scopeNonDemo($query);
    }

    public function employeeType(): BelongsTo
    {
        return $this->belongsTo(Reference::class, 'employee_type_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }
}
