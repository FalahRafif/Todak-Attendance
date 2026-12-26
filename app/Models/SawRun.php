<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid',
    'period_type',
    'year',
    'month',
    'start_date',
    'end_date',
    'months_in_period',
    'total_employees',
    'criteria_snapshot',
    'generated_at',
    'generated_by',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class SawRun extends Model
{
    use HasFactory, HasManualSoftDeletes;

    public const PERIOD_MONTHLY = 'monthly';

    public const PERIOD_ANNUAL = 'annual';

    public const PERIOD_SEMESTER = 'semester';

    protected $table = 'saw_runs';

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'months_in_period' => 'integer',
            'total_employees' => 'integer',
            'criteria_snapshot' => 'array',
            'generated_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(SawResult::class, 'run_id');
    }

    public function isAnnual(): bool
    {
        return $this->period_type === self::PERIOD_ANNUAL;
    }

    public function isSemester(): bool
    {
        return $this->period_type === self::PERIOD_SEMESTER;
    }

    /**
     * Periode lebih dari satu bulan (semester atau tahunan): nilai V = rata-rata V bulanan.
     */
    public function isMultiMonth(): bool
    {
        return $this->period_type !== self::PERIOD_MONTHLY;
    }
}
