<?php

namespace App\Services\Hrd;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use Illuminate\Support\Str;

/**
 * Departemen dan posisi bawaan untuk karyawan yang belum punya keduanya (mis. hasil impor fingerprint), agar daftar
 * filter dan laporan tetap terisi. Nama bawaan dapat diganti lewat Master Data.
 */
class MasterDataDefaultsService
{
    public const DEPARTMENT = 'Umum';

    public const POSITION = 'Karyawan';

    public function departmentId(): int
    {
        return Department::query()->firstOrCreate(['name' => self::DEPARTMENT], ['uuid' => (string) Str::uuid(), 'description' => 'Bawaan untuk karyawan yang belum punya departemen'])->id;
    }

    public function positionId(): int
    {
        return Position::query()->firstOrCreate(['name' => self::POSITION], ['uuid' => (string) Str::uuid(), 'description' => 'Bawaan untuk karyawan yang belum punya posisi', 'department_id' => $this->departmentId()])->id;
    }

    /**
     * Mengisi departemen dan posisi yang kosong; mengembalikan jumlah karyawan yang kolomnya diisi.
     */
    public function fillMissing(): int
    {
        $missing = Employee::query()->whereNull('department_id')->orWhereNull('position_id')->count();
        if ($missing === 0) {
            return 0;
        }
        $departmentId = $this->departmentId();
        $positionId = $this->positionId();
        Employee::query()->whereNull('department_id')->update(['department_id' => $departmentId]);
        Employee::query()->whereNull('position_id')->update(['position_id' => $positionId]);

        return $missing;
    }
}
