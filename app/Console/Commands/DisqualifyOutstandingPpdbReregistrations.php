<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ppdb\PpdbReregistrationPolicy;
use Illuminate\Console\Command;

final class DisqualifyOutstandingPpdbReregistrations extends Command
{
    protected $signature = 'ppdb:disqualify-reregistration';

    protected $description = 'Gugurkan pendaftar PPDB yang tidak memenuhi kuota atau batas akhir daftar ulang.';

    public function handle(PpdbReregistrationPolicy $policy): int
    {
        $this->info('Pendaftaran gugur: '.$policy->disqualifyOutstanding());

        return self::SUCCESS;
    }
}
