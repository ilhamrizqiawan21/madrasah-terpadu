<?php

declare(strict_types=1);

use App\Enums\FeeRecurrence;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PpdbApplicant;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ppdb\PpdbService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    Storage::fake('local');
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);

    config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
    config()->set('services.midtrans.client_key', 'SB-Mid-client-test-key');
    config()->set('services.midtrans.is_production', false);

    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create([
        'name' => '2027/2028',
        'starts_on' => '2027-07-13',
        'ends_on' => '2027-12-19',
    ]);
    $this->wave = PpdbWave::query()->create([
        'unit_id' => $this->unit->id,
        'academic_year_id' => $this->year->id,
        'name' => 'Gelombang 1',
        'quota' => 10,
        'form_fee' => 150000,
        'requirements' => "Kartu Keluarga*\nAkta Kelahiran",
        'opens_on' => '2026-12-01',
        'closes_on' => '2027-01-31',
        'verification_deadline' => '2027-01-15',
        'test_schedule' => 'Sabtu, 20 Des 2026 · 08.00',
        'announcement_on' => '2026-12-22',
        'contact' => 'Bu Nur · 0812-3456-7890',
        'is_active' => true,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

function createPortalStudentApplicant(array $extra = []): array
{
    return app(PpdbService::class)->registerOnline([
        'ppdb_wave_id' => test()->wave->id,
        'name' => 'Rizki Ramadhan',
        'gender' => 'L',
        'birth_place' => 'Kolaka',
        'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1',
        'father_name' => 'Ayah Rizki',
        'mother_name' => 'Ibu Rizki',
        'parent_phone' => '081234567890',
        'guardian_type' => 'father',
        ...$extra,
    ], null, []);
}

test('tamu ditolak dan peran selain siswa mendapat 403 pada rute portal pendaftar', function (): void {
    $this->get(route('student.home'))->assertRedirect(route('login'));
    $this->get(route('student.portal.documents'))->assertRedirect(route('login'));
    $this->get(route('student.portal.billing'))->assertRedirect(route('login'));

    $guardian = User::factory()->create();
    $guardian->assignRole(RoleEnum::Guardian->value);

    $this->actingAs($guardian)->get(route('student.home'))->assertForbidden();
    $this->actingAs($guardian)->get(route('student.portal.documents'))->assertForbidden();
    $this->actingAs($guardian)->get(route('student.portal.billing'))->assertForbidden();
});

test('beranda portal menampilkan linimasa 6 tahap dan kartu perlu tindakan, serta hasil seleksi tersembunyi sebelum diumumkan', function (): void {
    $registered = createPortalStudentApplicant();
    /** @var PpdbApplicant $applicant */
    $applicant = $registered['applicant'];
    $user = User::query()->findOrFail($applicant->user_id);

    // Meski panitia sudah menilai lulus, hasil seleksi wajib tersembunyi sebelum `announced_at` diisi.
    $applicant->forceFill([
        'academic_score' => 88,
        'interview_score' => 92,
        'decision' => 'passed',
    ])->save();

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/home')
            ->where('applicant.registration_number', $applicant->registration_number)
            ->has('summary.timeline', 6)
            ->where('summary.action_needed.target', 'billing')
            ->where('summary.contact', 'Bu Nur · 0812-3456-7890'));

    $this->actingAs($user)
        ->get(route('student.portal.announcements'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/announcements')
            ->where('selection.announced', false)
            ->where('selection.decision', null)
            ->where('selection.academic_score', null)
            ->where('selection.interview_score', null));
});

test('pendaftar dapat mengunggah berkas di portal dan tidak dapat mengunduh berkas pendaftar lain (IDOR)', function (): void {
    $first = createPortalStudentApplicant();
    $second = createPortalStudentApplicant([
        'name' => 'Siti Aminah',
        'birth_date' => '2020-05-01',
        'parent_phone' => '081299998888',
    ]);

    $firstUser = User::query()->findOrFail($first['applicant']->user_id);
    $secondUser = User::query()->findOrFail($second['applicant']->user_id);

    $this->actingAs($firstUser)
        ->post(route('student.portal.documents.upload'), [
            'requirement' => 'Kartu Keluarga',
            'document' => UploadedFile::fake()->create('kk.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect();

    $doc = $first['applicant']->documents()->sole();

    $this->actingAs($firstUser)
        ->get(route('student.portal.documents.download', $doc))
        ->assertOk();

    $this->actingAs($secondUser)
        ->get(route('student.portal.documents.download', $doc))
        ->assertNotFound();
});

test('pembayaran biaya formulir dari akun idempoten dan order milik pendaftar lain ditolak 404', function (): void {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-portal-1',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-portal-1',
        ], 201),
    ]);

    $first = createPortalStudentApplicant();
    $second = createPortalStudentApplicant([
        'name' => 'Budi Santoso',
        'birth_date' => '2020-06-10',
        'parent_phone' => '081277776666',
    ]);

    $firstUser = User::query()->findOrFail($first['applicant']->user_id);
    $secondUser = User::query()->findOrFail($second['applicant']->user_id);

    $this->actingAs($firstUser)
        ->post(route('student.portal.billing.pay'))
        ->assertRedirect();

    $order = PaymentOrder::query()
        ->where('ppdb_applicant_id', $first['applicant']->id)
        ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
        ->sole();

    expect($order->gross_amount)->toBe(150000)
        ->and($order->status)->toBe(PaymentOrderStatus::Pending);

    // Bayar kedua kali saat order masih pending harus memakai ulang order yang sama (idempoten).
    $this->actingAs($firstUser)
        ->post(route('student.portal.billing.pay'))
        ->assertRedirect(route('student.portal.payment.show', $order));

    expect(PaymentOrder::query()->where('ppdb_applicant_id', $first['applicant']->id)->count())->toBe(1);

    // IDOR: pendaftar lain tidak boleh melihat halaman bayar order milik pendaftar pertama.
    $this->actingAs($secondUser)
        ->get(route('student.portal.payment.show', $order))
        ->assertNotFound();
});

test('setelah konversi, portal tetap tampil selama masa transisi hingga starts_on dan menampilkan tagihan siswa, lalu beralih ke portal siswa biasa', function (): void {
    $registered = createPortalStudentApplicant();
    /** @var PpdbApplicant $applicant */
    $applicant = $registered['applicant'];
    $user = User::query()->findOrFail($applicant->user_id);

    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $applicant->forceFill(['status' => PpdbApplicant::PAID, 'decision' => 'passed'])->save();
    $classroom = Classroom::factory()->for($this->unit)->for($this->year)->create(['name' => '1-A']);
    app(PpdbService::class)->convert([$applicant->id], $classroom->id, $admin);
    $applicant->refresh();

    $feeType = FeeType::query()->create([
        'unit_id' => $this->unit->id,
        'name' => 'Daftar Ulang',
        'category' => 'other',
        'recurrence' => FeeRecurrence::Once->value,
        'default_amount' => 500000,
        'is_active' => true,
    ]);
    Invoice::query()->create([
        'student_id' => $applicant->student_id,
        'fee_type_id' => $feeType->id,
        'description' => 'Daftar Ulang MI',
        'amount' => 500000,
        'adjustment_total' => 0,
        'paid_total' => 0,
        'due_date' => '2027-07-01',
        'status' => InvoiceStatus::Unpaid,
    ]);

    // Selama masih sebelum `2027-07-13`, /siswa tetap menampilkan portal calon siswa dan tagihan siswa.
    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('student/portal/home'));

    $this->actingAs($user)
        ->get(route('student.portal.billing'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('student/portal/billing')
            ->where('studentInvoices.0.description', 'Daftar Ulang MI'));

    // Tepat pada tanggal mulai tahun ajaran (`2027-07-13`), /siswa beralih ke portal siswa biasa.
    Carbon::setTestNow('2027-07-13 07:00:00');

    $this->actingAs($user)
        ->get(route('student.home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('student/home'));

    $this->actingAs($user)
        ->get(route('student.portal.documents'))
        ->assertRedirect(route('student.home'));
});
