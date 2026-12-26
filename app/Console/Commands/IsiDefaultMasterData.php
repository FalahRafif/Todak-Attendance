<?php

namespace App\Console\Commands;

use App\Services\Hrd\MasterDataDefaultsService;
use Illuminate\Console\Command;

class IsiDefaultMasterData extends Command
{
    protected $signature = 'hrd:isi-default-master';

    protected $description = 'Isi departemen dan posisi bawaan untuk karyawan yang belum punya keduanya';

    public function handle(MasterDataDefaultsService $defaults): int
    {
        $this->info('Karyawan yang diisi: '.$defaults->fillMissing().'.');

        return self::SUCCESS;
    }
}
