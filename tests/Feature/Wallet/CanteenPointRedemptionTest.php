<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PointAccount;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\CanteenVoucher;
use App\Models\RewardOffer;
use App\Models\RewardRedemption;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\Attendance\StudentCardService;
use App\Services\Behavior\PointLedgerService;
use App\Services\Features\FeatureFlags;
use App\Services\Wallet\CanteenPosService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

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
