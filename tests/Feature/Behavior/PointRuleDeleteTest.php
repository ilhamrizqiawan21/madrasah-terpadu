<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\BehaviorRecord;
use App\Models\FeatureFlag;
use App\Models\PointRule;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

// ADR-083: aturan poin boleh dihapus bila belum dipakai; yang sudah dipakai hanya dinonaktifkan.

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    FeatureFlag::query()->updateOrCreate(['key' => Feature::Behavior->value], ['enabled' => true]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);
});

it('deletes an unused point rule and records an audit entry', function (): void {
    $rule = PointRule::factory()->create(['code' => 'P-99']);

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.rules.destroy', $rule))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PointRule::query()->whereKey($rule->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'point_rule.deleted')->where('subject_id', $rule->id)->exists())->toBeTrue();
});

it('refuses to delete a point rule already used by a behavior record', function (): void {
    $record = BehaviorRecord::factory()->create();
    $rule = $record->pointRule;

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.rules.destroy', $rule))
        ->assertSessionHasErrors('rule');

    expect(PointRule::query()->whereKey($rule->id)->exists())->toBeTrue()
        ->and(BehaviorRecord::query()->whereKey($record->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'point_rule.deleted')->exists())->toBeFalse();
});

it('refuses to delete system point rules even when unused', function (string $code): void {
    $rule = PointRule::factory()->create(['code' => $code]);

    $this->actingAs($this->admin)
        ->delete(route('admin.behavior.rules.destroy', $rule))
        ->assertSessionHasErrors('rule');

    expect(PointRule::query()->whereKey($rule->id)->exists())->toBeTrue();
})->with(['TGS-TELAT', 'PRS-NASIONAL-1', 'KBR-KELAS-TOP']);

it('forbids deleting without the manage permission', function (): void {
    $teacher = User::factory()->create();
    $teacher->assignRole(Role::Teacher->value);
    $rule = PointRule::factory()->create();

    $this->actingAs($teacher)
        ->delete(route('admin.behavior.rules.destroy', $rule))
        ->assertForbidden();

    expect(PointRule::query()->whereKey($rule->id)->exists())->toBeTrue();
});

it('limits unit-bound counselors to rules of their own unit', function (): void {
    $mi = Unit::factory()->create(['code' => 'MI']);
    $ra = Unit::factory()->create(['code' => 'RA']);
    $counselor = User::factory()->create();
    $counselor->assignRole(Role::Counselor->value);
    StaffProfile::query()->create(['user_id' => $counselor->id, 'unit_id' => $mi->id]);

    $own = PointRule::factory()->create(['unit_id' => $mi->id]);
    $other = PointRule::factory()->create(['unit_id' => $ra->id]);
    $global = PointRule::factory()->create(['unit_id' => null]);

    $this->actingAs($counselor)->delete(route('admin.behavior.rules.destroy', $other))->assertForbidden();
    $this->actingAs($counselor)->delete(route('admin.behavior.rules.destroy', $global))->assertForbidden();
    $this->actingAs($counselor)->delete(route('admin.behavior.rules.destroy', $own))->assertRedirect();

    expect(PointRule::query()->whereKey($own->id)->exists())->toBeFalse()
        ->and(PointRule::query()->whereKey([$other->id, $global->id])->count())->toBe(2);
});

it('tells the page which rules can be deleted and why not', function (): void {
    $used = BehaviorRecord::factory()->create()->pointRule;
    $used->update(['code' => 'X9-USED']);
    $free = PointRule::factory()->create(['code' => 'X9-FREE']);
    $system = PointRule::factory()->create(['code' => 'PRS-X9-1']);

    $this->actingAs($this->admin)
        ->get(route('admin.behavior.rules.index', ['search' => 'X9']))
        ->assertInertia(function (Assert $page) use ($used, $free, $system): void {
            $rows = collect($page->toArray()['props']['rules']['data'])->keyBy('id');

            expect($rows[$free->id]['can_delete'])->toBeTrue()
                ->and($rows[$free->id]['delete_block_reason'])->toBeNull()
                ->and($rows[$used->id]['delete_block_reason'])->toContain('Sudah dipakai')
                ->and($rows[$system->id]['delete_block_reason'])->toContain('Aturan sistem');
        });
});
