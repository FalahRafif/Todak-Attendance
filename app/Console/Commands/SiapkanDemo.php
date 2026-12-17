<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Position;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SiapkanDemo extends Command
{
    protected $signature = 'demo:siapkan {--karyawan= : Jumlah karyawan demo (bawaan dari config/demo.php)}';

    protected $description = 'Buat atau perbarui akun HRD demo, karyawan demo, dan Lokasi Demo (idempotent; kata sandi dari .env)';

    public function handle(): int
    {
        $min = (int) config('demo.min_password_length');
        $passwords = ['DEMO_HRD_PASSWORD' => (string) config('demo.hrd_password'), 'DEMO_EMPLOYEE_PASSWORD' => (string) config('demo.employee_password')];
        foreach ($passwords as $name => $value) {
            if (mb_strlen($value) < $min) {
                $this->error("{$name} wajib diisi di .env (minimal {$min} karakter).");

                return self::FAILURE;
            }
        }

        $employeeRole = DB::table('roles')->where('name', 'Employee')->value('id');
        $hrdRole = DB::table('roles')->where('name', 'HRD')->value('id');
        if (! $employeeRole || ! $hrdRole) {
            $this->error('Peran Employee atau HRD tidak ditemukan. Pastikan migrasi sudah selesai.');

            return self::FAILURE;
        }

        $count = max(1, min(100, (int) ($this->option('karyawan') ?: config('demo.employee_count'))));
        $now = now();
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($passwords, $employeeRole, $hrdRole, $count, $now, &$created, &$updated): void {
            $department = Department::query()->firstOrCreate(
                ['name' => (string) config('demo.department')],
                ['uuid' => (string) Str::uuid(), 'description' => 'Akun demo publik'],
            );
            $position = Position::query()->firstOrCreate(
                ['name' => 'Peserta Demo'],
                ['uuid' => (string) Str::uuid(), 'description' => 'Akun demo publik', 'department_id' => $department->id],
            );

            $cfg = (array) config('demo.location');
            $locationValues = ['address' => 'Lokasi contoh untuk akun demo (bukan kantor asli)', 'latitude' => $cfg['latitude'], 'longitude' => $cfg['longitude'], 'radius_meter' => $cfg['radius_meter'], 'is_active' => true, 'delete_status' => false, 'updated_at' => $now];
            $locationId = DB::table('work_locations')->where('name', $cfg['name'])->value('id');
            if ($locationId) {
                DB::table('work_locations')->where('id', $locationId)->update($locationValues);
            } else {
                $locationId = DB::table('work_locations')->insertGetId($locationValues + ['uuid' => (string) Str::uuid(), 'name' => $cfg['name'], 'is_default' => false, 'created_at' => $now]);
            }

            $shiftId = DB::table('shifts')->where('name', 'Reguler 08.00-17.00')->value('id')
                ?? DB::table('shifts')->insertGetId([
                    'uuid' => (string) Str::uuid(), 'name' => 'Reguler 08.00-17.00', 'start_time' => '08:00:00', 'end_time' => '17:00:00',
                    'check_in_start_time' => '05:00:00', 'check_in_end_time' => '23:59:00', 'check_out_start_time' => '08:00:00',
                    'check_out_end_time' => '23:59:00', 'late_tolerance_minutes' => 30, 'is_overnight' => false, 'is_active' => true,
                    'applicable_days' => 'weekday', 'delete_status' => false, 'created_at' => $now, 'updated_at' => $now,
                ]);

            $upsertUser = function (string $name, string $username, string $email, int $roleId, string $password) use ($now, &$created, &$updated): int {
                $values = ['name' => $name, 'username' => $username, 'role_id' => $roleId, 'password' => Hash::make($password), 'is_demo' => true, 'delete_status' => false, 'email_verified_at' => $now, 'updated_at' => $now];
                $existing = DB::table('users')->where('email', $email)->value('id');
                if ($existing) {
                    DB::table('users')->where('id', $existing)->update($values);
                    $updated++;

                    return (int) $existing;
                }
                $created++;

                return (int) DB::table('users')->insertGetId($values + ['uuid' => (string) Str::uuid(), 'email' => $email, 'created_at' => $now]);
            };

            $upsertUser('HRD Demo', 'hrd-demo', (string) config('demo.hrd_email'), (int) $hrdRole, $passwords['DEMO_HRD_PASSWORD']);

            for ($i = 1; $i <= $count; $i++) {
                $number = sprintf('%02d', $i);
                $userId = $upsertUser('Demo '.$number, 'demo-'.$number, sprintf((string) config('demo.employee_email_pattern'), $i), (int) $employeeRole, $passwords['DEMO_EMPLOYEE_PASSWORD']);

                $employeeValues = ['user_id' => $userId, 'full_name' => 'Demo '.$number, 'department_id' => $department->id, 'position_id' => $position->id, 'work_location_id' => $locationId, 'shift_id' => $shiftId, 'is_active' => true, 'delete_status' => false, 'updated_at' => $now];
                $employeeId = DB::table('employees')->where('employee_number', 'DEMO-'.$number)->value('id');
                if ($employeeId) {
                    DB::table('employees')->where('id', $employeeId)->update($employeeValues);
                } else {
                    DB::table('employees')->insert($employeeValues + ['uuid' => (string) Str::uuid(), 'employee_number' => 'DEMO-'.$number, 'join_date' => '2025-01-01', 'created_at' => $now]);
                }
            }
        });

        $this->info("Akun demo siap: 1 HRD demo dan {$count} karyawan demo (akun dibuat: {$created}, diperbarui: {$updated}).");
        $this->line('Kata sandi diambil dari DEMO_HRD_PASSWORD dan DEMO_EMPLOYEE_PASSWORD; tidak dicetak.');

        return self::SUCCESS;
    }
}
