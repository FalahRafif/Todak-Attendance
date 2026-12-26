<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Akun contoh dari migrasi lama (kata sandi "password"). Dimatikan di luar local dan testing.
     *
     * @var array<int, string>
     */
    private const LEGACY_EMAILS = [
        'test@example.com',
        'karyawan@klikabsen.local',
        'karyawan-kontrak@klikabsen.local',
        'interns@klikabsen.local',
        'employee@klikabsen.local',
    ];

    /**
     * Pada lingkungan selain local dan testing: kata sandi admin@klikabsen.local dan hrd@klikabsen.local diganti dengan
     * INITIAL_ADMIN_PASSWORD dan INITIAL_HRD_PASSWORD (wajib, minimal 12 karakter, tidak boleh sama), dan akun contoh
     * lain diberi kata sandi acak yang tidak diketahui siapa pun. Pengembangan dan tes lokal tidak berubah.
     */
    public function up(): void
    {
        if (app()->environment(['local', 'testing'])) {
            return;
        }

        $min = (int) config('initial_accounts.min_length', 12);
        $admin = (string) config('initial_accounts.admin_password');
        $hrd = (string) config('initial_accounts.hrd_password');

        foreach (['INITIAL_ADMIN_PASSWORD' => $admin, 'INITIAL_HRD_PASSWORD' => $hrd] as $name => $value) {
            if (mb_strlen($value) < $min) {
                throw new RuntimeException("$name wajib diisi di .env (minimal $min karakter) pada lingkungan selain local dan testing, supaya akun bawaan tidak memakai kata sandi \"password\".");
            }
        }

        if ($admin === $hrd) {
            throw new RuntimeException('INITIAL_ADMIN_PASSWORD dan INITIAL_HRD_PASSWORD tidak boleh sama.');
        }

        $now = now();

        DB::table('users')->where('email', 'admin@klikabsen.local')->update(['password' => Hash::make($admin), 'remember_token' => null, 'updated_at' => $now]);
        DB::table('users')->where('email', 'hrd@klikabsen.local')->update(['password' => Hash::make($hrd), 'remember_token' => null, 'updated_at' => $now]);

        foreach (self::LEGACY_EMAILS as $email) {
            DB::table('users')->where('email', $email)->update(['password' => Hash::make(Str::random(48)), 'remember_token' => null, 'updated_at' => $now]);
        }
    }

    /**
     * Kata sandi lama tidak dipulihkan (sengaja): rollback tidak boleh mengembalikan kata sandi "password".
     */
    public function down(): void
    {
        //
    }
};
