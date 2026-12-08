<?php

declare(strict_types=1);

use App\Enums\PpdbFlow;
use App\Enums\Role as RoleEnum;
use App\Enums\SettingKey;
use App\Models\AcademicYear;
use App\Models\PpdbApplicant;
use App\Models\PpdbApplicantDocument;
use App\Models\PpdbWave;
use App\Models\Unit;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->unit = Unit::factory()->create(['code' => 'MI', 'name' => 'MI Darul Istiqomah']);
    $this->year = AcademicYear::factory()->active()->create(['name' => '2027/2028', 'starts_on' => '2027-07-01']);
});

afterEach(fn () => Carbon::setTestNow());

function publicWave(array $extra = []): PpdbWave
{
    return PpdbWave::query()->create([
        'unit_id' => test()->unit->id, 'academic_year_id' => test()->year->id, 'name' => 'Gelombang 1', 'quota' => 2,
        'form_fee' => 150000, 'requirements' => "KK\nAkta", 'opens_on' => '2026-12-01', 'closes_on' => '2027-01-31', 'is_active' => true, ...$extra,
    ]);
}

function onlinePayload(int $waveId, array $extra = []): array
{
    return [
        'ppdb_wave_id' => $waveId, 'name' => 'Ahmad  Fauzan', 'gender' => 'L', 'birth_place' => 'Kolaka', 'birth_date' => '2020-03-15',
        'address' => 'Jl. Pemuda 1', 'father_name' => 'Ayah Fauzan', 'mother_name' => 'Ibu Fauzan', 'parent_phone' => '081234567890',
        'guardian_type' => 'father', 'consent' => '1', ...$extra,
    ];
}

test('pendaftaran bertahap membuat akun tanpa meminta berkas yang baru terbuka setelah uang pangkal lunas', function (): void {
    $wave = publicWave(['flow' => PpdbFlow::Staged, 'requirements' => 'Kartu Keluarga *']);
    $this->get('/ppdb/daftar')->assertOk()->assertDontSee('name="documents[0]"', false);
    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasNoErrors();
    $applicant = PpdbApplicant::query()->sole();
    expect($applicant->user_id)->not->toBeNull()
        ->and($applicant->documents()->count())->toBe(0);
    $this->post('/ppdb/daftar', onlinePayload($wave->id, [
        'name' => 'Calon Berikutnya',
        'documents' => [UploadedFile::fake()->create('kk.pdf', 10, 'application/pdf')],
    ]))->assertSessionHasErrors('documents');
});

test('status publik gelombang: ditutup, belum dibuka, lewat tanggal, kuota penuh, dibuka', function (): void {
    $today = CarbonImmutable::parse('2026-12-10');
    $wave = publicWave();

    expect($wave->publicStatus(0, $today))->toBe(PpdbWave::STATUS_OPEN)
        ->and($wave->publicStatus(2, $today))->toBe(PpdbWave::STATUS_FULL)
        ->and($wave->publicStatus(0, CarbonImmutable::parse('2026-11-30')))->toBe(PpdbWave::STATUS_UPCOMING)
        ->and($wave->publicStatus(0, CarbonImmutable::parse('2027-02-01')))->toBe(PpdbWave::STATUS_ENDED)
        ->and($wave->publicStatus(0, CarbonImmutable::parse('2027-01-31')))->toBe(PpdbWave::STATUS_OPEN);

    $wave->is_active = false;
    expect($wave->publicStatus(0, $today))->toBe(PpdbWave::STATUS_CLOSED);
});

test('tanpa gelombang terbuka: tidak ada tautan PPDB di beranda, halaman PPDB tetap ada, formulir dialihkan', function (): void {
    publicWave(['is_active' => false]);

    $this->get('/')->assertOk()->assertDontSee('href="/ppdb"', false)->assertDontSee('Penerimaan Siswa Baru');
    $this->get('/ppdb')->assertOk()->assertSee('belum ada gelombang pendaftaran');
    $this->get('/ppdb/daftar')->assertRedirect(route('site.ppdb.index'));
});

test('gelombang terbuka tampil di beranda, menu, dan halaman PPDB tanpa kuota; gelombang mendatang hanya di halaman PPDB', function (): void {
    publicWave(['quota' => 137]);
    publicWave(['name' => 'Gelombang 2', 'opens_on' => '2027-02-01', 'closes_on' => '2027-03-31']);

    $this->get('/')->assertOk()->assertSee('href="/ppdb"', false)->assertSee('Penerimaan Siswa Baru')->assertSee('Gelombang 1')->assertDontSee('Gelombang 2');
    $this->get('/ppdb')->assertOk()
        ->assertSee('Gelombang 1')->assertSee('Rp 150.000')->assertSee('<li>KK</li>', false)
        ->assertSee('Segera dibuka')->assertSee('Gelombang 2')
        ->assertDontSee('137');
    $this->get('/sitemap.xml')->assertSee(url('/ppdb'), false);
});

test('pendaftaran online: nomor otomatis, asal online, belum bayar; nama dan tanggal lahir yang sama ditolak', function (): void {
    Storage::fake('local');
    $wave = publicWave();

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['photo' => UploadedFile::fake()->image('foto.jpg')]))
        ->assertSessionHasNoErrors()->assertRedirect(route('site.ppdb.registered'));

    $applicant = PpdbApplicant::query()->sole();
    expect($applicant->registration_number)->toBe('MI-0001')
        ->and($applicant->name)->toBe('Ahmad Fauzan')
        ->and($applicant->source)->toBe(PpdbApplicant::SOURCE_ONLINE)
        ->and($applicant->status)->toBe(PpdbApplicant::REGISTERED)
        ->and($applicant->created_by)->toBeNull();
    Storage::disk('local')->assertExists($applicant->photo_path);

    $this->get(route('site.ppdb.registered'))->assertOk()->assertSee('MI-0001')->assertSee('Rp 150.000');

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['name' => 'ahmad fauzan']))->assertSessionHasErrors('name');
    expect(PpdbApplicant::query()->count())->toBe(1);
});

test('pendaftaran online ditolak: honeypot terisi, tanpa persetujuan, gelombang kuota penuh atau belum dibuka', function (): void {
    $wave = publicWave(['quota' => 1]);
    $upcoming = publicWave(['name' => 'Gelombang 2', 'opens_on' => '2027-02-01', 'closes_on' => null]);

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['website' => 'http://spam.test']))->assertSessionHasErrors('name');
    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['consent' => null]))->assertSessionHasErrors('consent');
    $this->post('/ppdb/daftar', onlinePayload($upcoming->id))->assertSessionHasErrors('ppdb_wave_id');
    expect(PpdbApplicant::query()->count())->toBe(0);

    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasNoErrors();
    PpdbApplicant::query()->sole()->forceFill(['decision' => 'passed'])->save();

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['name' => 'Calon Lain']))->assertSessionHasErrors('ppdb_wave_id');
    $this->get('/')->assertDontSee('href="/ppdb"', false);
});

test('cek status memakai nomor pendaftaran dan tanggal lahir; data salah tidak membocorkan apa pun', function (): void {
    $wave = publicWave(['form_fee' => 0]);
    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasNoErrors();

    $this->post('/ppdb/cek', ['registration_number' => 'mi-0001', 'birth_date' => '2020-03-15'])
        ->assertSessionHasNoErrors()->assertRedirect(route('site.ppdb.check'));
    $this->get(route('site.ppdb.check'))->assertSee('Ahmad Fauzan')->assertSee('Formulir lunas')->assertSee('Belum diumumkan');

    $this->post('/ppdb/cek', ['registration_number' => 'MI-0001', 'birth_date' => '2020-03-16'])->assertSessionHasErrors('registration_number');
    $this->post('/ppdb/cek', ['registration_number' => 'MI-0099', 'birth_date' => '2020-03-15'])->assertSessionHasErrors('registration_number');
});

test('admin mengatur tanggal gelombang dan kontak panitia; kontak tampil di halaman PPDB', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $base = ['unit_id' => $this->unit->id, 'academic_year_id' => $this->year->id, 'name' => 'Gelombang 1', 'quota' => 10, 'form_fee' => 0, 'is_active' => '1'];

    $this->actingAs($admin)->post(route('admin.ppdb.waves.store'), [...$base, 'opens_on' => '2027-01-10', 'closes_on' => '2027-01-01'])->assertSessionHasErrors('closes_on');
    $this->actingAs($admin)->post(route('admin.ppdb.waves.store'), [...$base, 'opens_on' => '2026-12-01', 'closes_on' => '2027-01-31'])->assertSessionHasNoErrors();
    expect(PpdbWave::query()->sole()->closes_on?->toDateString())->toBe('2027-01-31');

    $this->actingAs($admin)->put(route('admin.ppdb.contact.update'), ['contact_name' => 'Ustadzah Rina', 'whatsapp' => '0812 3456 7890'])->assertSessionHasNoErrors();
    expect(app(SettingsRepository::class)->get(SettingKey::PpdbWhatsapp))->toBe('0812 3456 7890');

    auth()->logout();
    $this->get('/ppdb')->assertSee('Panitia PPDB MI: Ustadzah Rina')->assertSee('https://wa.me/6281234567890', false);
});

test('admin dapat mengatur kontak panitia PPDB terpisah untuk MI, RA, dan TPQ', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);

    $this->actingAs($admin)->put(route('admin.ppdb.contact.update'), [
        'contacts' => [
            'MI' => ['contact_name' => 'Admin PPDB MI', 'whatsapp' => '082311666155'],
            'RA' => ['contact_name' => 'Admin PPDB RA', 'whatsapp' => '081233334444'],
            'TPQ' => ['contact_name' => 'Admin PPDB TPQ', 'whatsapp' => '085255556666'],
        ],
    ])->assertSessionHasNoErrors();

    $settings = app(SettingsRepository::class);
    expect($settings->get(SettingKey::PpdbWhatsappMi))->toBe('082311666155')
        ->and($settings->get(SettingKey::PpdbWhatsappRa))->toBe('081233334444')
        ->and($settings->get(SettingKey::PpdbWhatsappTpq))->toBe('085255556666');

    auth()->logout();
    $this->get('/ppdb')
        ->assertSee('Panitia PPDB MI: Admin PPDB MI')
        ->assertSee('https://wa.me/6282311666155', false)
        ->assertSee('Panitia PPDB RA: Admin PPDB RA')
        ->assertSee('https://wa.me/6281233334444', false)
        ->assertSee('Panitia PPDB TPQ: Admin PPDB TPQ')
        ->assertSee('https://wa.me/6285255556666', false);
});

test('berkas persyaratan: tersimpan privat, dibuka admin, terikat pendaftarnya, terhapus bersama pendaftar', function (): void {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::Admin->value);
    $wave = publicWave();

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['documents' => [
        0 => UploadedFile::fake()->create('kk.pdf', 800, 'application/pdf'),
        1 => UploadedFile::fake()->image('akta.jpg'),
    ]]))->assertSessionHasNoErrors();
    $this->get(route('site.ppdb.registered'))->assertSee('2 berkas persyaratan diterima');

    $applicant = PpdbApplicant::query()->sole();
    $docs = $applicant->documents;
    expect($docs)->toHaveCount(2)->and($docs[0]->original_name)->toBe('kk.pdf')->and($docs[0]->requirement)->toBe('KK')->and($docs[1]->requirement)->toBe('Akta')->and($docs[1]->mime_type)->toBe('image/jpeg');
    Storage::disk('local')->assertExists($docs->pluck('path')->all());

    $this->actingAs($admin)->get(route('admin.ppdb.applicants.document', [$applicant, $docs[1]]))->assertOk()->assertHeader('content-type', 'image/jpeg');
    $this->actingAs($admin)->get(route('admin.ppdb.applicants.index'))->assertInertia(fn ($page) => $page->where('applicants.data.0.documents.0.name', 'kk.pdf'));

    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['name' => 'Calon Dua', 'documents' => [0 => UploadedFile::fake()->create('kk2.pdf', 10, 'application/pdf')]]))->assertSessionHasNoErrors();
    $other = PpdbApplicant::query()->where('name', 'Calon Dua')->sole();
    $this->actingAs($admin)->get(route('admin.ppdb.applicants.document', [$other, $docs[0]]))->assertNotFound();
    auth()->logout();
    $this->get(route('admin.ppdb.applicants.document', [$applicant, $docs[0]]))->assertRedirect(route('login'));

    $this->actingAs($admin)->delete(route('admin.ppdb.applicants.destroy', $applicant), ['reason' => 'Data uji coba'])->assertSessionHasNoErrors();
    expect(PpdbApplicant::query()->whereKey($applicant->id)->exists())->toBeFalse()
        ->and(PpdbApplicant::withTrashed()->whereKey($applicant->id)->first()?->trashed())->toBeTrue()
        ->and(PpdbApplicantDocument::query()->count())->toBe(3);
    Storage::disk('local')->assertExists($docs->pluck('path')->all());
});

test('berkas persyaratan ditolak: slot wajib kosong, jenis bukan PDF/JPG/PNG, atau lebih dari 5 MB', function (): void {
    Storage::fake('local');
    $wave = publicWave();
    $wave->update(['requirements' => "KK *\nAkta"]);
    $kk = fn () => UploadedFile::fake()->create('kk.pdf', 10, 'application/pdf');

    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasErrors('documents.0');
    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['documents' => [0 => $kk(), 1 => UploadedFile::fake()->create('x.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')]]))->assertSessionHasErrors('documents.1');
    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['documents' => [0 => UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')]]))->assertSessionHasErrors('documents.0');

    expect(PpdbApplicant::query()->count())->toBe(0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('slot persyaratan: baris berakhiran * wajib, baris kosong dilewati, maksimal sepuluh', function (): void {
    $wave = publicWave(['requirements' => "KK *\n\n Akta Lahir \nIjazah*"]);

    expect($wave->requirementSlots())->toBe([
        ['key' => 0, 'label' => 'KK', 'required' => true],
        ['key' => 1, 'label' => 'Akta Lahir', 'required' => false],
        ['key' => 2, 'label' => 'Ijazah', 'required' => true],
    ]);
});

test('pendaftaran online membuat akun wali dari nomor HP; sandi tampil sekali dan bisa dipakai login', function (): void {
    Storage::fake('local');
    $wave = publicWave(['requirements' => null]);

    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasNoErrors();
    $page = $this->get(route('site.ppdb.registered'))->assertOk()->assertSee('Akun portal orang tua')->assertSee('081234567890');
    $user = User::query()->where('username', '081234567890')->sole();
    expect($user->hasRole(RoleEnum::Guardian->value))->toBeTrue()->and($user->guardian->students()->count())->toBe(0);

    preg_match('/Kata sandi<\/dt><dd[^>]*>([^<]+)</', $page->getContent(), $m);
    expect($m[1] ?? '')->not->toBe('');
    $this->post(route('login.store'), ['email' => '081234567890', 'password' => $m[1]])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($user);

    foreach (['guardian.home', 'guardian.account', 'guardian.notifications.index', 'guardian.agenda'] as $route) {
        $this->actingAs($user)->get(route($route))->assertOk();
    }
});

test('nomor HP yang sudah punya akun wali dipakai ulang: tidak ada akun ganda dan sandi tidak ditampilkan', function (): void {
    Storage::fake('local');
    $wave = publicWave(['requirements' => null]);

    $this->post('/ppdb/daftar', onlinePayload($wave->id))->assertSessionHasNoErrors();
    $this->post('/ppdb/daftar', onlinePayload($wave->id, ['name' => 'Adik Fauzan']))->assertSessionHasNoErrors();

    expect(User::query()->where('username', '081234567890')->count())->toBe(1);
    // Hanya satu kata sandi yang tampil: akun calon siswa (ADR-047). Akun wali yang sudah ada tidak menampilkan sandi.
    $html = $this->get(route('site.ppdb.registered'))->assertSee('sudah punya akun')->assertSee('Akun calon siswa')->getContent();
    expect(substr_count((string) $html, 'Kata sandi</dt>'))->toBe(1);
});

test('baris persyaratan berawalan # tampil sebagai ketentuan info saja dan bukan kotak unggah', function (): void {
    $wave = publicWave(['requirements' => "# Usia minimal 6 tahun\nKartu Keluarga *\nAkta Lahir"]);

    expect($wave->requirementSlots())->toHaveCount(2)
        ->and($wave->requirementNotes())->toBe(['Usia minimal 6 tahun']);

    $this->get('/ppdb')
        ->assertOk()
        ->assertSee('Ketentuan pendaftaran')
        ->assertSee('Usia minimal 6 tahun')
        ->assertSee('Kartu Keluarga');

    $this->get(route('site.ppdb.create', ['gelombang' => $wave->id]))
        ->assertOk()
        ->assertSee('Kartu Keluarga')
        ->assertSee('Akta Lahir')
        ->assertDontSee('name="documents[2]"', false);
});
