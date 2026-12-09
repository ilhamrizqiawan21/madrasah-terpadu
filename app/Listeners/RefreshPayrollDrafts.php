<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PayrollMasterChanged;
use App\Models\User;
use App\Services\Accounting\PayrollService;

final class RefreshPayrollDrafts
{
    public function __construct(private readonly PayrollService $payroll) {}

    public function handle(PayrollMasterChanged $event): void
    {
        $actor = User::query()->find($event->actorId);
        if ($actor === null) {
            return;
        }
        $this->payroll->syncCurrentMonthDrafts($actor, $event->forceRateStaffIds);
    }
}
