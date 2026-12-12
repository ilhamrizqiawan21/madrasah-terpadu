<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\User;
use App\Support\UnitScope;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::InvoicesView->value);
    }

    /** Pengguna terikat unit hanya melihat tagihan siswa unitnya (ADR-050 butir 8); pengguna lintas unit tidak dibatasi. */
    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->can(Permission::InvoicesView->value)) {
            return false;
        }

        if (UnitScope::boundUnitId($user) === null) {
            return true;
        }

        $unitId = Student::withTrashed()->whereKey($invoice->student_id)->value('unit_id');

        return UnitScope::allows($user, $unitId === null ? null : (int) $unitId);
    }

    public function issue(User $user): bool
    {
        return $user->can(Permission::InvoicesIssue->value);
    }

    public function adjust(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::InvoicesAdjust->value);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::InvoicesAdjust->value);
    }

    public function restore(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::InvoicesAdjust->value);
    }
}
