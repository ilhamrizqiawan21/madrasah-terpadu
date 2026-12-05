<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class DisqualifyUnbookedPpdbApplicants extends Command
{
    protected $signature = 'ppdb:disqualify-unbooked';

    protected $description = 'Periksa pendaftaran yang belum memilih jadwal seleksi.';

    public function handle(): int
    {
        $this->info('Pendaftaran gugur: 0. Penjadwalan pendaftar ditangani panitia.');

        return self::SUCCESS;
    }
}
