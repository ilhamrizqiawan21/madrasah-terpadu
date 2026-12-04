<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ppdb\PpdbSelectionSessionService;
use Illuminate\Console\Command;

final class DisqualifyUnbookedPpdbApplicants extends Command
{
    protected $signature = 'ppdb:disqualify-unbooked';

    protected $description = 'Gugurkan pendaftaran alur bertahap yang belum memilih sesi setelah tenggat.';

    public function handle(PpdbSelectionSessionService $sessions): int
    {
        $this->info('Pendaftaran gugur: '.$sessions->disqualifyUnbooked());

        return self::SUCCESS;
    }
}
