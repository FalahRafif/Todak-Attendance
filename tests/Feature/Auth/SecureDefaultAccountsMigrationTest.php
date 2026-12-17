<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class SecureDefaultAccountsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_PASSWORD = 'Admin-Awal-2026-Aman';

    private const HRD_PASSWORD = 'Hrd-Awal-2026-Aman!';

    private const LEGACY = ['test@example.com', 'karyawan@klikabsen.local', 'karyawan-kontrak@klikabsen.local', 'interns@klikabsen.local', 'employee@klikabsen.local'];

    protected function setUp(): void
    {
        // Migrasi lama butuh MySQL pada database uji terpisah (lihat LoginAccessTest).
        if (in_array(getenv('DB_CONNECTION'), [false, '', 'sqlite'], true)) {
            $this->markTestSkipped('Butuh MySQL pada database uji terpisah.');
        }

        parent::setUp();
    }

    public function test_default_accounts_keep_the_known_password_in_local_and_testing(): void
    {
        $this->migration()->up();

        $this->assertTrue(Hash::check('password', $this->passwordOf('admin@klikabsen.local')));
        $this->assertTrue(Hash::check('password', $this->passwordOf('hrd@klikabsen.local')));
    }

    public function test_production_replaces_admin_and_hrd_passwords_and_disables_the_example_accounts(): void
    {
        $this->useProduction(self::ADMIN_PASSWORD, self::HRD_PASSWORD);

        $this->migration()->up();

        $this->assertTrue(Hash::check(self::ADMIN_PASSWORD, $this->passwordOf('admin@klikabsen.local')));
        $this->assertTrue(Hash::check(self::HRD_PASSWORD, $this->passwordOf('hrd@klikabsen.local')));
        $this->assertFalse(Hash::check('password', $this->passwordOf('admin@klikabsen.local')));
        $this->assertFalse(Hash::check('password', $this->passwordOf('hrd@klikabsen.local')));

        foreach (self::LEGACY as $email) {
            $this->assertFalse(Hash::check('password', $this->passwordOf($email)), "$email masih memakai kata sandi bawaan");
        }
    }

    public function test_production_requires_both_initial_passwords(): void
    {
        $this->useProduction(null, self::HRD_PASSWORD);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('INITIAL_ADMIN_PASSWORD');

        $this->migration()->up();
    }

    public function test_production_rejects_short_passwords(): void
    {
        $this->useProduction('pendek', self::HRD_PASSWORD);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('minimal 12 karakter');

        $this->migration()->up();
    }

    public function test_production_rejects_the_same_password_for_admin_and_hrd(): void
    {
        $this->useProduction(self::ADMIN_PASSWORD, self::ADMIN_PASSWORD);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('tidak boleh sama');

        $this->migration()->up();
    }

    private function useProduction(?string $admin, ?string $hrd): void
    {
        $this->app->instance('env', 'production');
        config(['initial_accounts.admin_password' => $admin, 'initial_accounts.hrd_password' => $hrd]);
    }

    private function passwordOf(string $email): string
    {
        return (string) DB::table('users')->where('email', $email)->value('password');
    }

    /**
     * Memakai pemuat migrasi (resolvePath bersifat protected, jadi lewat refleksi) supaya kelas anonim di berkas
     * migrasi tidak dideklarasikan dua kali.
     */
    private function migration(): object
    {
        $migrator = app('migrator');
        $resolve = new ReflectionMethod($migrator, 'resolvePath');

        return $resolve->invoke($migrator, database_path('migrations/0.0.8/001_000_008_000001_secure_default_accounts.php'));
    }
}
