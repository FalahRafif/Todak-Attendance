<?php

namespace Database\Seeders\Simulation;

/**
 * Hari libur nasional dan cuti bersama pada jendela simulasi (Des 2025 - Nov 2026), dibaca dari lampiran
 * SKB 3 Menteri: Tahun 2026 = SKB No. 1497/2025, 2/2025, 5/2025 (ditetapkan 19 September 2025);
 * Desember 2025 = SKB No. 1017/2024, 2/2024, 2/2024. Rincian dan cara verifikasi:
 * 02-artikel-ilmiah-0839/kelompok/kerja/rancangan-seeder_v01.md pada repo dokumen.
 *
 * Simulasi hanya memakai libur NASIONAL ({@see self::all()}). Cuti bersama untuk swasta diatur pimpinan perusahaan
 * (diktum KEENAM SKB 2026), jadi tidak didaftarkan sebagai libur: hari itu hari kerja biasa dan karyawan baru
 * libur bila mengajukan cuti. Daftar cuti bersama tetap disimpan sebagai acuan di {@see self::collective()}.
 */
final class OfficialHolidays
{
    public const NATIONAL = 'national';

    public const COLLECTIVE = 'collective';

    /**
     * Libur nasional saja (dipakai simulasi dan seeder).
     *
     * @return array<int, array{date: string, name: string, type: string}>
     */
    public static function all(): array
    {
        return array_values(array_filter(self::source(), fn (array $holiday): bool => $holiday['type'] === self::NATIONAL));
    }

    /**
     * Cuti bersama (acuan saja, tidak dipakai simulasi).
     *
     * @return array<int, array{date: string, name: string, type: string}>
     */
    public static function collective(): array
    {
        return array_values(array_filter(self::source(), fn (array $holiday): bool => $holiday['type'] === self::COLLECTIVE));
    }

    /**
     * Daftar lengkap hasil verifikasi lampiran SKB (libur nasional dan cuti bersama).
     *
     * @return array<int, array{date: string, name: string, type: string}>
     */
    private static function source(): array
    {
        return [
            ['date' => '2025-12-25', 'name' => 'Kelahiran Yesus Kristus', 'type' => self::NATIONAL],
            ['date' => '2025-12-26', 'name' => 'Cuti Bersama Kelahiran Yesus Kristus', 'type' => self::COLLECTIVE],
            ['date' => '2026-01-01', 'name' => 'Tahun Baru 2026 Masehi', 'type' => self::NATIONAL],
            ['date' => '2026-01-16', 'name' => 'Isra Mikraj Nabi Muhammad S.A.W.', 'type' => self::NATIONAL],
            ['date' => '2026-02-16', 'name' => 'Cuti Bersama Tahun Baru Imlek 2577 Kongzili', 'type' => self::COLLECTIVE],
            ['date' => '2026-02-17', 'name' => 'Tahun Baru Imlek 2577 Kongzili', 'type' => self::NATIONAL],
            ['date' => '2026-03-18', 'name' => 'Cuti Bersama Hari Suci Nyepi (Tahun Baru Saka 1948)', 'type' => self::COLLECTIVE],
            ['date' => '2026-03-19', 'name' => 'Hari Suci Nyepi (Tahun Baru Saka 1948)', 'type' => self::NATIONAL],
            ['date' => '2026-03-20', 'name' => 'Cuti Bersama Idul Fitri 1447 Hijriah', 'type' => self::COLLECTIVE],
            ['date' => '2026-03-21', 'name' => 'Idul Fitri 1447 Hijriah', 'type' => self::NATIONAL],
            ['date' => '2026-03-22', 'name' => 'Idul Fitri 1447 Hijriah', 'type' => self::NATIONAL],
            ['date' => '2026-03-23', 'name' => 'Cuti Bersama Idul Fitri 1447 Hijriah', 'type' => self::COLLECTIVE],
            ['date' => '2026-03-24', 'name' => 'Cuti Bersama Idul Fitri 1447 Hijriah', 'type' => self::COLLECTIVE],
            ['date' => '2026-04-03', 'name' => 'Wafat Yesus Kristus', 'type' => self::NATIONAL],
            ['date' => '2026-04-05', 'name' => 'Kebangkitan Yesus Kristus (Paskah)', 'type' => self::NATIONAL],
            ['date' => '2026-05-01', 'name' => 'Hari Buruh Internasional', 'type' => self::NATIONAL],
            ['date' => '2026-05-14', 'name' => 'Kenaikan Yesus Kristus', 'type' => self::NATIONAL],
            ['date' => '2026-05-15', 'name' => 'Cuti Bersama Kenaikan Yesus Kristus', 'type' => self::COLLECTIVE],
            ['date' => '2026-05-27', 'name' => 'Idul Adha 1447 Hijriah', 'type' => self::NATIONAL],
            ['date' => '2026-05-28', 'name' => 'Cuti Bersama Idul Adha 1447 Hijriah', 'type' => self::COLLECTIVE],
            ['date' => '2026-05-31', 'name' => 'Hari Raya Waisak 2570 BE', 'type' => self::NATIONAL],
            ['date' => '2026-06-01', 'name' => 'Hari Lahir Pancasila', 'type' => self::NATIONAL],
            ['date' => '2026-06-16', 'name' => '1 Muharam Tahun Baru Islam 1448 Hijriah', 'type' => self::NATIONAL],
            ['date' => '2026-08-17', 'name' => 'Proklamasi Kemerdekaan', 'type' => self::NATIONAL],
            ['date' => '2026-08-25', 'name' => 'Maulid Nabi Muhammad S.A.W.', 'type' => self::NATIONAL],
        ];
    }

    /**
     * @return array<string, true>
     */
    public static function dateSet(): array
    {
        $set = [];
        foreach (self::all() as $holiday) {
            $set[$holiday['date']] = true;
        }

        return $set;
    }
}
