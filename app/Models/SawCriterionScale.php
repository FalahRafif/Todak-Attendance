<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uuid',
    'criterion_id',
    'rating',
    'min_value',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class SawCriterionScale extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected $table = 'saw_criterion_scales';

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'min_value' => 'float',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(SawCriterion::class, 'criterion_id');
    }
}
