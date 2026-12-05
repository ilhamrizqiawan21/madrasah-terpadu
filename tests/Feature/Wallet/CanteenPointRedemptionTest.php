<?php

declare(strict_types=1);

use App\Enums\BehaviorRecordStatus;
use App\Enums\Feature;
use App\Enums\PointAccount;
use App\Enums\PointCategory;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\CanteenVoucher;
use App\Models\Guardian;
use App\Models\RewardOffer;
use App\Models\RewardRedemption;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\StudentCardService;
use App\Services\Behavior\PointLedgerService;
use App\Services\Features\FeatureFlags;
use App\Services\Wallet\CanteenPosService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(RoleEnum::Admin->value);
    app(FeatureFlags::class)->update([Feature::Rewards->value => true, Feature::Wallet->value => true], $this->admin);
    $this->cashier = User::factory()->create();
    $this->cashier->assignRole(RoleEnum::CanteenCashier->value);
    $this->unit = Unit::factory()->create();
    $this->year = AcademicYear::factory()->active()->create();
    $this->student = Student::factory()->for($this->unit)->create();
    app(PointLedgerService::class)->post($this->student, $this->year, PointAccount::Merit, 40, $this->student, 'seed-merit');

    $this->offer = RewardOffer::query()->create([
        'unit_id' => $this->unit->id, 'name' => 'Jajan 5rb', 'cost_points' => 20, 'voucher_amount' => 5_000,
        'voucher_valid_days' => 1, 'is_active' => true, 'redeem_at_canteen' => true, 'min_balance' => 30,
    ]);
    $this->bkOnly = RewardOffer::query()->create([
        'unit_id' => null, 'name' => 'Buku tulis', 'cost_points' => 10, 'voucher_amount' => 3_000,
        'voucher_valid_days' => 7, 'is_active' => true,
    ]);
});

test('kasir melihat poin dan penawaran yang layak, lalu menukar tanpa persetujuan BK', function (): void {
    $token = app(StudentCardService::class)->issueQr($this->student, $this->admin)['token'];
    $lookup = app(CanteenPosService::class)->lookupByToken($token);
    expect($lookup['points']['balance'])->toBe(40)
        ->and($lookup['points']['offers'])->toHaveCount(1)
        ->and($lookup['points']['offers'][0]['eligible'])->toBeTrue();

    $this->actingAs($this->cashier)->postJson(route('canteen.redeem-points'), [
        'student_id' => $this->student->id, 'reward_offer_id' => $this->offer->id,
    ])->assertOk()
        ->assertJsonPath('points.balance', 20)
        ->assertJsonPath('vouchers.total_remaining', 5_000)
        // Sisa 20 poin di bawah batas layak 30: penawaran tampil tetapi tidak bisa ditukar lagi.
        ->assertJsonPath('points.offers.0.eligible', false)
        ->assertJsonPath('points.offers.0.note', 'Minimal 30 poin');

    expect(RewardRedemption::query()->sole())->status->toBe('approved')->decided_by->toBe($this->cashier->id)
        ->and(CanteenVoucher::query()->sole()->amount)->toBe(5_000);

    $this->actingAs($this->cashier)->postJson(route('canteen.redeem-points'), [
        'student_id' => $this->student->id, 'reward_offer_id' => $this->offer->id,
    ])->assertStatus(422)->assertJsonPath('message', 'Poin kebaikan belum layak ditukar: 20 dari minimal 30 poin.');
});

test('penawaran yang tidak ditandai tukar di kantin tetap lewat BK', function (): void {
    $this->actingAs($this->cashier)->postJson(route('canteen.redeem-points'), [
        'student_id' => $this->student->id, 'reward_offer_id' => $this->bkOnly->id,
    ])->assertStatus(422);
    expect(RewardRedemption::query()->count())->toBe(0);
});

test('admin dan BK mengatur penawaran tukar di kantin beserta batas poin layak', function (): void {
    $bk = User::factory()->create();
    $bk->assignRole(RoleEnum::Counselor->value);
    $this->actingAs($bk)->put(route('admin.behavior.rewards.offers.update', $this->bkOnly), [
        'unit_id' => null, 'name' => 'Buku tulis', 'cost_points' => 10, 'voucher_amount' => 3_000,
        'voucher_valid_days' => 7, 'stock' => null, 'redeem_at_canteen' => true, 'min_balance' => 15,
    ])->assertSessionHasNoErrors();

    expect($this->bkOnly->fresh())->redeem_at_canteen->toBeTrue()->min_balance->toBe(15);
});

test('siswa melihat poin perkembangan bulanan dan kelayakan kantin yang sama dengan kasir', function (): void {
    app(FeatureFlags::class)->update([Feature::Behavior->value => true], $this->admin);
    $this->travelTo(CarbonImmutable::parse('2027-03-20 10:00', 'Asia/Makassar'));
    $this->year->update(['starts_on' => '2027-01-01', 'ends_on' => '2027-06-30']);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    $this->student->forceFill(['user_id' => $user->id])->save();
    BehaviorRecord::factory()->create(['student_id' => $this->student->id, 'academic_year_id' => $this->year->id, 'category' => PointCategory::GoodDeed, 'points' => 10, 'occurred_on' => '2027-02-03']);
    BehaviorRecord::factory()->create(['student_id' => $this->student->id, 'academic_year_id' => $this->year->id, 'category' => PointCategory::Violation, 'points' => 5, 'occurred_on' => '2027-03-02']);
    BehaviorRecord::factory()->create(['student_id' => $this->student->id, 'academic_year_id' => $this->year->id, 'category' => PointCategory::Achievement, 'points' => 7, 'occurred_on' => '2027-03-05', 'status' => BehaviorRecordStatus::Voided]);

    $this->actingAs($user)->get(route('student.points'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('student/points')
            ->where('summary.merit', 40)
            ->where('monthly', [
                ['month' => '2027-01', 'merit' => 0, 'violation' => 0],
                ['month' => '2027-02', 'merit' => 10, 'violation' => 0],
                ['month' => '2027-03', 'merit' => 0, 'violation' => 5],
            ])
            ->has('records', 2)
            // Kantin butuh minimal saldo 30 (bukan hanya biaya 20): 40 poin layak.
            ->where('offers.0.id', $this->bkOnly->id)->where('offers.1.at_canteen', true)
            ->where('offers.1.needed', 30)->where('offers.1.eligible', true));
    $this->actingAs($user)->get(route('student.home'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('points.merit', 40));
});

test('wali melihat kekurangan poin kantin sesuai minimal saldo dan tidak bisa mengajukan penawaran kantin ke BK', function (): void {
    app(FeatureFlags::class)->update([Feature::Behavior->value => true], $this->admin);
    $this->offer->update(['min_balance' => 50]);
    $guardianUser = User::factory()->create();
    $guardianUser->assignRole(RoleEnum::Guardian->value);
    $guardian = Guardian::factory()->create(['user_id' => $guardianUser->id]);
    $this->student->guardians()->attach($guardian->id, ['relation' => 'ayah', 'is_primary' => true]);

    $this->actingAs($guardianUser)->get(route('guardian.students.behavior.index', $this->student))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('offers.1.eligible', false)->where('offers.1.shortfall', 10)->has('monthly'));
    $this->actingAs($guardianUser)->post(route('guardian.students.behavior.redeem', $this->student), ['reward_offer_id' => $this->offer->id])
        ->assertSessionHasErrors('reward_offer_id');
    expect(RewardRedemption::query()->count())->toBe(0);
});

test('siswa lain dan akun tanpa data siswa tidak bisa membuka poin', function (): void {
    app(FeatureFlags::class)->update([Feature::Behavior->value => true], $this->admin);
    $user = User::factory()->create();
    $user->assignRole(RoleEnum::Student->value);
    $this->actingAs($user)->get(route('student.points'))->assertNotFound();
    $this->actingAs($this->cashier)->get(route('student.points'))->assertForbidden();
});
