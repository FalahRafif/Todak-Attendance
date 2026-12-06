<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid',
    'run_id',
    'employee_id',
    'months_counted',
    'metrics',
    'ratings',
    'normalized',
    'monthly_values',
    'preference_value',
    'rank_no',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class SawResult extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected $table = 'saw_results';

    protected function casts(): array
    {
        return [
            'months_counted' => 'integer',
            'metrics' => 'array',
            'ratings' => 'array',
            'normalized' => 'array',
            'monthly_values' => 'array',
            'preference_value' => 'float',
            'rank_no' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(SawRun::class, 'run_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
