<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'uuid',
    'code',
    'name',
    'description',
    'metric_key',
    'unit',
    'type',
    'rating_best_high',
    'weight',
    'sort_order',
    'is_active',
    'is_bonus',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class SawCriterion extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected $table = 'saw_criteria';

    protected function casts(): array
    {
        return [
            'weight' => 'float',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_bonus' => 'boolean',
            'rating_best_high' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function scales(): HasMany
    {
        return $this->hasMany(SawCriterionScale::class, 'criterion_id')->orderBy('rating');
    }

    public function isBenefit(): bool
    {
        return $this->type === 'benefit';
    }
}
