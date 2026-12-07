<?php

declare(strict_types=1);

use App\Enums\PaymentOrderStatus;
use App\Enums\Permission;
use App\Enums\PpdbFlow;
use App\Enums\Role;
use App\Models\AcademicYear;
use App\Models\CashBox;
use App\Models\FeeType;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\StaffProfile;
use App\Models\Unit;
use App\Models\User;
use App\Services\Accounting\CashBoxService;
use App\Services\Payments\PaymentOrderService;
use App\Services\Ppdb\PpdbEntranceBillService;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-06 10:00:00', 'Asia/Makassar'));
    Notification::fake();
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->unit = Unit::factory()->create(['code' => 'RA']);
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Role::Admin->value);

    $this->otherUnit = Unit::factory()->create(['code' => 'MI']);
    $this->otherStaff = User::factory()->create();
    $this->otherStaff->assignRole(Role::Teacher->value);
    $this->otherStaff->givePermissionTo(Permission::StudentsManage->value);
    StaffProfile::query()->create(['user_id' => $this->otherStaff->id, 'unit_id' => $this->otherUnit->id]);

    $this->spp = FeeType::factory()->create([
        'unit_id' => $this->unit->id,
        'category' => FeeType::CATEGORY_SPP,
        'default_amount' => 500000,
        'is_active' => true,
    ]);

    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => AcademicYear::factory()->create(['starts_on' => '2027-07-01'])->id,
        'name' => 'Gelombang 1 RA',
        'quota' => 10,
        'form_fee' => 100000,
        'flow' => PpdbFlow::Staged,
        'is_active' => true,
    ]);

    app(PpdbEntranceBillService::class)->configureComponents(
        $this->wave,
        [
            'L' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
        ],
        $this->admin,
        $this->spp->id,
        500000,
    );

    $this->makeApplicant = function (string $number): PpdbApplicant {
        $user = User::factory()->create();
        $user->assignRole(Role::Student->value);

        $applicant = new PpdbApplicant;
        $applicant->forceFill([
            'unit_id' => $this->unit->id,
            'ppdb_wave_id' => $this->wave->id,
            'registration_number' => $number,
            'name' => 'Pendaftar '.$number,
            'gender' => 'L',
            'status' => PpdbApplicant::REGISTERED,
            'decision' => 'pending',
            'user_id' => $user->id,
        ])->save();

        return $applicant->fresh();
    };
});

test('prop Inertia can_* dan blocked_reason akurat untuk kondisi RA-0001-like dan kondisi terkunci', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-ui', 'redirect_url' => 'https://snap.test/ui'], 201),
    ]);

    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);

    $applicant = ($this->makeApplicant)('RA-0001');
    $ppdb->pay($applicant, $box->id, $this->admin);
    $ppdb->score($applicant->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);
    $bill = $applicant->fresh()->entranceBill;
    app(PaymentOrderService::class)->createForPpdbEntrance($bill, $applicant->user);
    $ppdb->cancelPayment($applicant->fresh(), 'Batal formulir uji', $this->admin);

    // Ubah SPP gelombang menjadi 250.000 agar ada pratinjau selisih -250.000
    $billService->configureComponents(
        $this->wave->fresh(),
        [
            'L' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
        ],
        $this->admin,
        $this->spp->id,
        250000,
    );

    $this->actingAs($this->admin)->get(route('admin.ppdb.applicants.index', ['unit_id' => $this->unit->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('applicants.data.0.id', $applicant->id)
            ->where('applicants.data.0.can_void_bill', true)
            ->where('applicants.data.0.void_bill_blocked_reason', null)
            ->where('applicants.data.0.can_reissue_bill', true)
            ->where('applicants.data.0.reissue_bill_blocked_reason', null)
            ->where('applicants.data.0.reissue_preview.current_amount', 1500000)
            ->where('applicants.data.0.reissue_preview.new_amount', 1250000)
            ->where('applicants.data.0.reissue_preview.difference', -250000)
            ->where('applicants.data.0.can_reset_decision', false)
            ->where('applicants.data.0.reset_decision_blocked_reason', $ppdb->resetDecisionBlockedReason($applicant->fresh(), forUi: true))
            ->where('applicants.data.0.can_archive', true)
            ->where('applicants.data.0.archive_blocked_reason', null));
});

test('rute batalkan tagihan, terbitkan ulang, kembalikan keputusan, dan arsip berfungsi penuh serta menolak alasan kosong, lintas unit, dan kasus terblokir', function (): void {
    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);

    $applicant = ($this->makeApplicant)('RA-0002');
    $ppdb->pay($applicant, $box->id, $this->admin);
    $ppdb->score($applicant->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);

    // Ubah tarif SPP gelombang menjadi 250.000
    $billService->configureComponents(
        $this->wave->fresh(),
        [
            'L' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
            'P' => [['name' => 'Uang pembangunan', 'amount' => 1000000]],
        ],
        $this->admin,
        $this->spp->id,
        250000,
    );

    // 1. Tolak alasan kosong pada 4 rute
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.void', $applicant), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.reissue', $applicant), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.decision.reset', $applicant), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->admin)->delete(route('admin.ppdb.applicants.destroy', $applicant), ['reason' => ''])->assertSessionHasErrors('reason');

    // 2. Tolak lintas unit (UnitScope) -> 403
    $this->actingAs($this->otherStaff)->post(route('admin.ppdb.applicants.entrance-bill.void', $applicant), ['reason' => 'Sah'])->assertForbidden();
    $this->actingAs($this->otherStaff)->post(route('admin.ppdb.applicants.entrance-bill.reissue', $applicant), ['reason' => 'Sah'])->assertForbidden();
    $this->actingAs($this->otherStaff)->post(route('admin.ppdb.applicants.decision.reset', $applicant), ['reason' => 'Sah'])->assertForbidden();
    $this->actingAs($this->otherStaff)->delete(route('admin.ppdb.applicants.destroy', $applicant), ['reason' => 'Sah'])->assertForbidden();

    // 3. Kasus terblokir mengembalikan pesan yang persis sama dengan blocked_reason
    $expectedResetBlocked = $ppdb->resetDecisionBlockedReason($applicant->fresh(), forUi: true);
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.decision.reset', $applicant), ['reason' => 'Coba reset'])
        ->assertSessionHasErrors(['applicant' => $expectedResetBlocked]);

    $expectedArchiveBlocked = $ppdb->archiveBlockedReason($applicant->fresh());
    $this->actingAs($this->admin)->delete(route('admin.ppdb.applicants.destroy', $applicant), ['reason' => 'Coba hapus'])
        ->assertSessionHasErrors(['applicant' => $expectedArchiveBlocked]);

    // 4. Terbitkan ulang berhasil (nominal baru 1.250.000)
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.reissue', $applicant), ['reason' => 'Sesuaikan SPP gelombang'])
        ->assertSessionHasNoErrors();
    expect($applicant->fresh()->entranceBill->amount)->toBe(1250000);

    // 5. Batalkan tagihan berhasil
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.void', $applicant), ['reason' => 'Batalkan tagihan dulu'])
        ->assertSessionHasNoErrors();
    expect($applicant->fresh()->entranceBill)->toBeNull();

    // Kasus terblokir untuk void/reissue tanpa tagihan aktif mengembalikan pesan yang sama dengan blocked_reason
    $expectedVoidBlocked = $billService->voidBlockedReason($applicant->fresh(), null);
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.void', $applicant), ['reason' => 'Coba lagi'])
        ->assertSessionHasErrors(['bill' => $expectedVoidBlocked]);

    // 6. Kembalikan ke Belum dinilai berhasil
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.decision.reset', $applicant), ['reason' => 'Salah menilai'])
        ->assertSessionHasNoErrors();
    expect($applicant->fresh()->decision)->toBe('pending')
        ->and($applicant->fresh()->result_announced_at)->toBeNull();

    // 7. Setelah formulir dibatalkan, hapus pendaftar (arsip) lewat rute berhasil
    $ppdb->cancelPayment($applicant->fresh(), 'Batal formulir', $this->admin);
    $this->actingAs($this->admin)->delete(route('admin.ppdb.applicants.destroy', $applicant), ['reason' => 'Pendaftar uji coba'])
        ->assertSessionHasNoErrors();
    expect(PpdbApplicant::query()->whereKey($applicant->id)->exists())->toBeFalse()
        ->and(PpdbApplicant::withTrashed()->whereKey($applicant->id)->first()?->trashed())->toBeTrue();
});

test('tagihan lunas menolak pembatalan dan penerbitan ulang dengan pesan sama seperti blocked_reason', function (): void {
    $ppdb = app(PpdbService::class);
    $billService = app(PpdbEntranceBillService::class);
    $box = app(CashBoxService::class)->defaultFor($this->unit->id, CashBox::KIND_CASH);

    $applicant = ($this->makeApplicant)('RA-0003');
    $ppdb->pay($applicant, $box->id, $this->admin);
    $ppdb->score($applicant->fresh(), 90, 90, 'passed', 'Lulus', $this->admin);
    $bill = $applicant->fresh()->entranceBill;
    app(PpdbEntrancePaymentService::class)->payCash($bill, $box->id, $this->admin);

    $expectedVoid = $billService->voidBlockedReason($applicant->fresh(), $bill->fresh());
    $expectedReissue = $billService->reissueBlockedReason($applicant->fresh(), $bill->fresh());

    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.void', $applicant), ['reason' => 'Coba batal'])
        ->assertSessionHasErrors(['bill' => $expectedVoid]);
    $this->actingAs($this->admin)->post(route('admin.ppdb.applicants.entrance-bill.reissue', $applicant), ['reason' => 'Coba terbit ulang'])
        ->assertSessionHasErrors(['bill' => $expectedReissue]);

    // Order pending pada tagihan terpisah tetap dibatalkan saat voidBill dan status tercatat
    expect($bill->fresh()->isPaid())->toBeTrue()
        ->and(PaymentOrderStatus::Cancelled->value)->toBe('cancelled');
});
