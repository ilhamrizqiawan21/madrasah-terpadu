<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Master tunjangan atau tarif JP berubah: draf gaji bulan ini disegarkan otomatis (ADR-077).
 */
final class PayrollMasterChanged
{
    use Dispatchable;

    /**
     * @param  list<int>  $forceRateStaffIds  pegawai yang tarif drafnya harus mengikuti tarif berlaku walau sudah terisi
     */
    public function __construct(public readonly int $actorId, public readonly array $forceRateStaffIds = []) {}
}
