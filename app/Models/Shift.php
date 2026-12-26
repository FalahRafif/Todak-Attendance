<?php

namespace App\Models;

use Carbon\CarbonInterface;
use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid',
    'name',
    'start_time',
    'end_time',
    'check_in_start_time',
    'check_in_end_time',
    'check_out_start_time',
    'check_out_end_time',
    'late_tolerance_minutes',
    'is_overnight',
    'applicable_days',
    'custom_days',
    'is_active',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class Shift extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected function casts(): array
    {
        return [
            'late_tolerance_minutes' => 'integer',
            'is_overnight' => 'boolean',
            'applicable_days' => 'string',
            'custom_days' => 'array',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    /** Apakah shift ini berlaku pada tanggal tersebut (bawaan: Senin-Jumat). */
    public function appliesOn(CarbonInterface $date): bool
    {
        return match ($this->applicable_days ?: 'weekday') {
            'all' => true,
            'weekend' => $date->isWeekend(),
            'custom' => in_array(strtolower($date->englishDayOfWeek), (array) ($this->custom_days ?? []), true),
            default => $date->isWeekday(),
        };
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(EmployeeSchedule::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }
}
