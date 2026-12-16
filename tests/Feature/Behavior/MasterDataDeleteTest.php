<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\DisciplineThreshold;
use App\Models\FeatureFlag;
use App\Models\MemorizationTarget;
use App\Models\RewardOffer;
use App\Models\StaffProfile;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083 (T-2448): Target Hafalan selalu boleh dihapus; Penawaran Hadiah bila belum
// pernah ditukar; Ambang Disiplin bila belum memicu tindak lanjut.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    foreach ([Feature::Behavior, Feature::Rewards, Feature::Quran] as $feature) {
        FeatureFlag::query()->updateOrCreate(['key' => $feature->value], ['enabled' => true]);
    }

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
});

function unitBoundUser(Unit $unit, Permission $permission): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::Counselor->value);
    $user->givePermissionTo($permission->value);
    StaffProfile::query()->create(['user_id' => $user->id, 'unit_id' => $unit->id]);

    return $user;
}

function redeemOffer(RewardOffer $offer, User $by): void
{
    DB::table('reward_redemptions')->insert([
        'student_id' => Student::factory()->create()->id,
        'academic_year_id' => AcademicYear::factory()->create()->id,
        'reward_offer_id' => $offer->id,
        'cost_points' => $offer->cost_points,
        'voucher_amount' => $offer->voucher_amount,
        'requested_by' => $by->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function triggerThreshold(DisciplineThreshold $threshold): void
{
    DB::table('discipline_followups')->insert([
        'student_id' => Student::factory()->create()->id,
        'academic_year_id' => AcademicYear::factory()->create()->id,
        'discipline_threshold_id' => $threshold->id,
        'triggered_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

// --- Target hafalan

it('deletes a memorization target and records an audit entry', function (): void {
    $target = MemorizationTarget::factory()->create();

    $this->actingAs($this->admin)
        ->delete(route('admin.quran.targets.destroy', $target))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(MemorizationTarget::query()->whereKey($target->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'quran_target.deleted')->where('subject_id', $target->id)->exists())->toBeTrue();
});

it('guards memorization target deletion by permission and unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $own = MemorizationTarget::factory()->create(['unit_id' => $mi->id]);
    $other = MemorizationTarget::factory()->create(['unit_id' => $ra->id]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $this->actingAs($teacher)->delete(route('admin.quran.targets.destroy', $own))->assertForbidden();

    $bound = unitBoundUser($mi, Permission::QuranManage);
    $this->actingAs($bound)->delete(route('admin.quran.targets.destroy', $other))->assertForbidden();
    $this->actingAs($bound)->delete(route('admin.quran.targets.destroy', $own))->assertRedirect();

    expect(MemorizationTarget::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(MemorizationTarget::query()->whereKey($other->id)->exists())->toBeTrue();
});

// --- Penawaran hadiah

it('deletes an unredeemed reward offer together with its availability notices', function (): void {
    $offer = RewardOffer::factory()->create();
    DB::table('reward_offer_notices')->insert([
        'student_id' => Student::factory()->create()->id,
        'reward_offer_id' => $offer->id,
        'academic_year_id' => AcademicYear::factory()->create()->id,
        'notified_at' => now(),
    ]);

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.rewards.offers.destroy', $offer))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(RewardOffer::query()->whereKey($offer->id)->exists())->toBeFalse()
        ->and(DB::table('reward_offer_notices')->where('reward_offer_id', $offer->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'reward_offer.deleted')->where('subject_id', $offer->id)->exists())->toBeTrue();
});

it('refuses to delete a reward offer that was already redeemed', function (): void {
    $offer = RewardOffer::factory()->create();
    redeemOffer($offer, $this->admin);

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.rewards.offers.destroy', $offer))
        ->assertSessionHasErrors('offer');

    expect(RewardOffer::query()->whereKey($offer->id)->exists())->toBeTrue()
        ->and(DB::table('reward_redemptions')->where('reward_offer_id', $offer->id)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'reward_offer.deleted')->exists())->toBeFalse();
});

it('guards reward offer deletion by permission and unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $own = RewardOffer::factory()->create(['unit_id' => $mi->id]);
    $other = RewardOffer::factory()->create(['unit_id' => $ra->id]);
    $global = RewardOffer::factory()->create(['unit_id' => null]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $this->actingAs($teacher)->delete(route('admin.behavior.rewards.offers.destroy', $own))->assertForbidden();

    $bound = unitBoundUser($mi, Permission::RewardsApprove);
    $this->actingAs($bound)->delete(route('admin.behavior.rewards.offers.destroy', $other))->assertForbidden();
    $this->actingAs($bound)->delete(route('admin.behavior.rewards.offers.destroy', $global))->assertForbidden();
    $this->actingAs($bound)->delete(route('admin.behavior.rewards.offers.destroy', $own))->assertRedirect();

    expect(RewardOffer::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(RewardOffer::query()->whereKey([$other->id, $global->id])->count())->toBe(2);
});

it('tells the rewards page which offers can be deleted', function (): void {
    $free = RewardOffer::factory()->create();
    $used = RewardOffer::factory()->create();
    redeemOffer($used, $this->admin);

    $this->actingAs($this->admin)
        ->get(route('admin.behavior.rewards.index'))
        ->assertInertia(function (Assert $page) use ($free, $used): void {
            $rows = collect($page->toArray()['props']['offers'])->keyBy('id');

            expect($rows[$free->id]['can_delete'])->toBeTrue()
                ->and($rows[$free->id]['delete_block_reason'])->toBeNull()
                ->and($rows[$used->id]['delete_block_reason'])->toContain('ditukar');
        });
});

// --- Ambang disiplin

it('deletes an untriggered discipline threshold and records an audit entry', function (): void {
    $threshold = DisciplineThreshold::factory()->create();

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.thresholds.destroy', $threshold))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(DisciplineThreshold::query()->whereKey($threshold->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'threshold.deleted')->where('subject_id', $threshold->id)->exists())->toBeTrue();
});

it('refuses to delete a discipline threshold that already triggered a follow-up', function (): void {
    $threshold = DisciplineThreshold::factory()->create();
    triggerThreshold($threshold);

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.thresholds.destroy', $threshold))
        ->assertSessionHasErrors('threshold');

    expect(DisciplineThreshold::query()->whereKey($threshold->id)->exists())->toBeTrue()
        ->and(DB::table('discipline_followups')->where('discipline_threshold_id', $threshold->id)->count())->toBe(1);
});

it('guards discipline threshold deletion by permission and unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $own = DisciplineThreshold::factory()->create(['unit_id' => $mi->id]);
    $other = DisciplineThreshold::factory()->create(['unit_id' => $ra->id]);

    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $this->actingAs($teacher)->delete(route('admin.behavior.thresholds.destroy', $own))->assertForbidden();

    $bound = unitBoundUser($mi, Permission::ThresholdsManage);
    $this->actingAs($bound)->delete(route('admin.behavior.thresholds.destroy', $other))->assertForbidden();
    $this->actingAs($bound)->delete(route('admin.behavior.thresholds.destroy', $own))->assertRedirect();

    expect(DisciplineThreshold::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(DisciplineThreshold::query()->whereKey($other->id)->exists())->toBeTrue();
});

it('tells the discipline page which thresholds can be deleted', function (): void {
    $free = DisciplineThreshold::factory()->create(['points' => 25]);
    $used = DisciplineThreshold::factory()->create(['points' => 50]);
    triggerThreshold($used);

    $this->actingAs($this->admin)
        ->get(route('admin.behavior.discipline.index'))
        ->assertInertia(function (Assert $page) use ($free, $used): void {
            $rows = collect($page->toArray()['props']['thresholds'])->keyBy('id');

            expect($rows[$free->id]['delete_block_reason'])->toBeNull()
                ->and($rows[$used->id]['delete_block_reason'])->toContain('tindak lanjut');
        });
});
