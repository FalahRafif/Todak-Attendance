<?php

namespace App\Models;

use App\Models\Concerns\HasManualSoftDeletes;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat impor absensi dari ekspor mesin fingerprint (satu baris per berkas yang diimpor).
 */
#[Fillable([
    'uuid',
    'file_name',
    'source',
    'first_date',
    'last_date',
    'rows_total',
    'rows_created',
    'rows_updated',
    'rows_skipped',
    'rows_rejected',
    'summary',
    'imported_at',
    'imported_by',
    'created_at',
    'created_by',
    'updated_at',
    'updated_by',
    'deleted_at',
    'deleted_by',
    'delete_status',
])]
class AttendanceImport extends Model
{
    use HasFactory, HasManualSoftDeletes;

    protected $table = 'attendance_imports';

    protected function casts(): array
    {
        return [
            'first_date' => 'date',
            'last_date' => 'date',
            'rows_total' => 'integer',
            'rows_created' => 'integer',
            'rows_updated' => 'integer',
            'rows_skipped' => 'integer',
            'rows_rejected' => 'integer',
            'summary' => 'array',
            'imported_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
            'delete_status' => 'boolean',
        ];
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }
}
