<?php

namespace App\Console\Commands;

use App\Services\Demo\DemoDataService;
use Illuminate\Console\Command;

class BersihkanDemo extends Command
{
    protected $signature = 'demo:bersihkan';

    protected $description = 'Hapus data aktivitas akun dan karyawan demo (absensi, pengajuan, log, sesi); akunnya tetap ada';

    public function handle(DemoDataService $demo): int
    {
        $counts = $demo->purge();

        foreach ($counts as $jenis => $jumlah) {
            $this->line(str_pad($jenis, 20).$jumlah);
        }
        $this->info('Data demo dibersihkan.');

        return self::SUCCESS;
    }
}
