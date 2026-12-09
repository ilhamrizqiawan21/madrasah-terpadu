<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newPermissions = [];
        foreach (PermissionEnum::cases() as $permission) {
            if (Permission::findOrCreate($permission->value, 'web')->wasRecentlyCreated) {
                $newPermissions[] = $permission->value;
            }
        }

        // Seeder dijalankan di setiap rilis. Izin peran yang sudah ada diatur admin lewat
        // Peran & Hak Akses, jadi hanya peran baru (atau izin baru) yang menerima bawaan.
        // Admin selalu memegang semua izin.
        foreach ($this->rolePermissions() as $roleValue => $permissions) {
            $names = array_map(static fn (PermissionEnum $permission): string => $permission->value, $permissions);
            $role = Role::findOrCreate($roleValue, 'web');

            if ($roleValue === RoleEnum::Admin->value || $role->wasRecentlyCreated) {
                $role->syncPermissions($names);

                continue;
            }

            $role->givePermissionTo(array_values(array_intersect($names, $newPermissions)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<string, list<PermissionEnum>>
     */
    private function rolePermissions(): array
    {
        return [
            RoleEnum::Admin->value => PermissionEnum::cases(),
            RoleEnum::Treasurer->value => [
                PermissionEnum::StudentsView,
                PermissionEnum::FeeTypesManage,
                PermissionEnum::SiblingsView,
                PermissionEnum::InvoicesView,
                PermissionEnum::InvoicesIssue,
                PermissionEnum::InvoicesAdjust,
                PermissionEnum::PaymentsReceive,
                PermissionEnum::PaymentsReverse,
                PermissionEnum::PaymentsReconcile,
                PermissionEnum::CanteenPos,
                PermissionEnum::WalletTopup,
                PermissionEnum::WalletManage,
                PermissionEnum::ReportsView,
                PermissionEnum::CashBookView,
                PermissionEnum::CashBookManage,
                PermissionEnum::PayrollManage,
                PermissionEnum::TeachingSessionsManage,
                PermissionEnum::CooperativeManage,
            ],
            RoleEnum::Teacher->value => [
                PermissionEnum::TeachingSessionsClaim,
                PermissionEnum::StudentsView,
                PermissionEnum::AttendanceView,
                PermissionEnum::AttendanceManage,
                PermissionEnum::BehaviorView,
                PermissionEnum::BehaviorRecord,
                PermissionEnum::HabitsVerify,
                PermissionEnum::QuranView,
                PermissionEnum::QuranRecord,
                PermissionEnum::AttitudeView,
                PermissionEnum::AttitudeLock,
                PermissionEnum::CbtView,
                PermissionEnum::CbtTeach,
                PermissionEnum::GradesView,
                PermissionEnum::GradesInput,
                PermissionEnum::TeachingModulesUpload,
                PermissionEnum::RoomsBook,
            ],
            RoleEnum::Counselor->value => [
                PermissionEnum::StudentsView,
                PermissionEnum::AttendanceView,
                PermissionEnum::BehaviorView,
                PermissionEnum::BehaviorRecord,
                PermissionEnum::BehaviorVoid,
                PermissionEnum::PointRulesManage,
                PermissionEnum::ThresholdsManage,
                PermissionEnum::RewardsApprove,
                PermissionEnum::ReportsView,
                PermissionEnum::AttitudeView,
                PermissionEnum::CounselingManage,
            ],
            RoleEnum::UnitHead->value => [
                PermissionEnum::TeachingSessionsClaim,
                PermissionEnum::UsersView,
                PermissionEnum::StudentsView,
                PermissionEnum::PpdbView,
                PermissionEnum::TeachingModulesReview,
                PermissionEnum::HelpdeskRespond,
                PermissionEnum::StudentsReview,
                PermissionEnum::CounselingView,
                PermissionEnum::AttendanceView,
                PermissionEnum::SiblingsView,
                PermissionEnum::InvoicesView,
                PermissionEnum::BehaviorView,
                PermissionEnum::QuranView,
                PermissionEnum::AttitudeView,
                PermissionEnum::AttitudeApprove,
                PermissionEnum::CbtView,
                // Kepala madrasah hanya memantau rapor (rapor-sts FR-KPL-07).
                PermissionEnum::GradesView,
                PermissionEnum::GradesMonitor,
                PermissionEnum::ReportsView,
            ],
            RoleEnum::FoundationAdvisor->value => [
                PermissionEnum::StudentsView,
                PermissionEnum::AttendanceView,
                PermissionEnum::SiblingsView,
                PermissionEnum::InvoicesView,
                PermissionEnum::CashBookView,
                PermissionEnum::BehaviorView,
                PermissionEnum::CounselingView,
                PermissionEnum::QuranView,
                PermissionEnum::AttitudeView,
                PermissionEnum::GradesView,
                PermissionEnum::GradesMonitor,
                PermissionEnum::ReportsView,
                PermissionEnum::AuditView,
            ],
            RoleEnum::GateOfficer->value => [
                PermissionEnum::AttendanceScan,
                PermissionEnum::FrontDeskManage,
            ],
            RoleEnum::CanteenCashier->value => [
                PermissionEnum::CanteenPos,
                PermissionEnum::WalletTopup,
            ],
            RoleEnum::Guardian->value => [],
            RoleEnum::Student->value => [],
        ];
    }
}
