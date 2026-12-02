<?php

declare(strict_types=1);

use App\Enums\Feature;
use App\Enums\PointCategory;
use App\Enums\PointSeverity;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\FeatureFlag;
use App\Models\PointRule;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\PointRuleSeeder;
use Database\Seeders\ProductionSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    FeatureFlag::query()->updateOrCreate(
        ['key' => Feature::Behavior->value],
        ['enabled' => true]
    );
});

test('aturan pelanggaran menyimpan tingkat keparahan, diaudit, dan menolak nilai tidak sah', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $unit = Unit::factory()->create(['code' => 'MI']);

    // Nilai di luar daftar ditolak
    $this->actingAs($admin)
        ->post(route('admin.behavior.rules.store'), [
            'unit_id' => $unit->id,
            'code' => 'P-INV',
            'name' => 'Tidak valid',
            'category' => PointCategory::Violation->value,
            'severity' => 'ekstrem',
            'points' => 5,
        ])
        ->assertSessionHasErrors('severity');

    // Simpan pelanggaran tingkat berat
    $this->actingAs($admin)
        ->post(route('admin.behavior.rules.store'), [
            'unit_id' => $unit->id,
            'code' => 'P-99',
            'name' => 'Berkelahi',
            'category' => PointCategory::Violation->value,
            'severity' => PointSeverity::Berat->value,
            'points' => 25,
        ])
        ->assertRedirect();

    $rule = PointRule::query()->where('code', 'P-99')->sole();
    expect($rule->severity)->toBe(PointSeverity::Berat);

    $audit = AuditLog::query()->where('action', 'point_rule.created')->latest('id')->first();
    expect($audit?->after['severity'] ?? null)->toBe('berat');

    // Ubah tingkat ke sedang
    $this->actingAs($admin)
        ->put(route('admin.behavior.rules.update', $rule), [
            'unit_id' => $unit->id,
            'code' => 'P-99',
            'name' => 'Berkelahi',
            'category' => PointCategory::Violation->value,
            'severity' => PointSeverity::Sedang->value,
            'points' => 25,
        ])
        ->assertRedirect();

    expect($rule->fresh()->severity)->toBe(PointSeverity::Sedang);
});

test('kategori prestasi dan kebaikan tidak menyimpan tingkat keparahan', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    $this->actingAs($admin)
        ->post(route('admin.behavior.rules.store'), [
            'code' => 'KB-99',
            'name' => 'Membantu teman',
            'category' => PointCategory::GoodDeed->value,
            'severity' => PointSeverity::Berat->value,
            'points' => 5,
        ])
        ->assertRedirect();

    $rule = PointRule::query()->where('code', 'KB-99')->sole();
    expect($rule->severity)->toBeNull();
});

test('impor Excel membaca kolom tingkat untuk pelanggaran dan menolak tingkat tidak valid', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);
    $unit = Unit::factory()->create(['code' => 'MI']);

    $tmp = tempnam(sys_get_temp_dir(), 'rules_sev_').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($tmp);
    $writer->addRow(Row::fromValues(['kode', 'nama', 'kategori', 'level', 'tingkat', 'poin']));
    $writer->addRow(Row::fromValues(['P-IMP1', 'Membawa HP', 'pelanggaran', '', 'berat', 20]));
    $writer->addRow(Row::fromValues(['P-IMP2', 'Tidak rapi', 'pelanggaran', '', '', 3]));
    $writer->addRow(Row::fromValues(['PR-IMP1', 'Juara 1', 'prestasi', 'Kabupaten', 'berat', 25]));
    $writer->addRow(Row::fromValues(['P-BAD', 'Salah tingkat', 'pelanggaran', '', 'parah', 5]));
    $writer->close();

    $file = new UploadedFile($tmp, 'aturan.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $this->actingAs($admin)
        ->post(route('admin.behavior.rules.import'), [
            'unit_id' => $unit->id,
            'file' => $file,
        ])
        ->assertSessionHas('warning')
        ->assertSessionHas('importErrors');

    expect(PointRule::query()->where('code', 'P-IMP1')->sole()->severity)->toBe(PointSeverity::Berat)
        ->and(PointRule::query()->where('code', 'P-IMP2')->sole()->severity)->toBe(PointSeverity::Ringan)
        ->and(PointRule::query()->where('code', 'PR-IMP1')->sole()->severity)->toBeNull()
        ->and(PointRule::query()->where('code', 'P-BAD')->exists())->toBeFalse();

    @unlink($tmp);
});

test('PointRuleSeeder mengisi tingkat awal P-01..P-05 dan tidak menimpa ubahan admin', function (): void {
    $this->seed(PointRuleSeeder::class);

    expect(PointRule::query()->whereNull('unit_id')->where('code', 'P-01')->sole()->severity)->toBe(PointSeverity::Sedang)
        ->and(PointRule::query()->whereNull('unit_id')->where('code', 'P-02')->sole()->severity)->toBe(PointSeverity::Sedang)
        ->and(PointRule::query()->whereNull('unit_id')->where('code', 'P-03')->sole()->severity)->toBe(PointSeverity::Ringan)
        ->and(PointRule::query()->whereNull('unit_id')->where('code', 'P-04')->sole()->severity)->toBe(PointSeverity::Sedang)
        ->and(PointRule::query()->whereNull('unit_id')->where('code', 'P-05')->sole()->severity)->toBe(PointSeverity::Ringan);

    $p03 = PointRule::query()->whereNull('unit_id')->where('code', 'P-03')->sole();
    $p03->update(['severity' => PointSeverity::Berat]);

    $this->seed(PointRuleSeeder::class);
    expect($p03->fresh()->severity)->toBe(PointSeverity::Berat);
});

test('halaman aturan poin menyaring berdasarkan tingkat dan mengirim daftar tingkat', function (): void {
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin->value);

    PointRule::factory()->create(['code' => 'P-R1', 'category' => PointCategory::Violation, 'severity' => PointSeverity::Ringan]);
    PointRule::factory()->create(['code' => 'P-B1', 'category' => PointCategory::Violation, 'severity' => PointSeverity::Berat]);

    $this->actingAs($admin)
        ->get(route('admin.behavior.rules.index', ['severity' => 'berat']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/behavior/rules')
            ->has('severities', 3)
            ->has('rules.data', 1)
            ->where('rules.data.0.code', 'P-B1')
            ->where('rules.data.0.severity', 'berat')
        );
});

test('ProductionSeeder menyemai aturan poin awal secara idempoten tanpa akun pengguna', function (): void {
    $this->seed(ProductionSeeder::class);
    $this->seed(ProductionSeeder::class);

    expect(PointRule::query()->whereNull('unit_id')->where('code', 'P-01')->exists())->toBeTrue()
        ->and(User::query()->count())->toBe(0);
});

test('migrasi pengisi tingkat mengubah aturan bawaan P-01, P-02, P-04 menjadi sedang tanpa menyentuh yang lain', function (): void {
    $unit = Unit::factory()->create(['code' => 'MI']);
    foreach (['P-01', 'P-02', 'P-03', 'P-04', 'P-05'] as $code) {
        PointRule::factory()->create([
            'unit_id' => null, 'code' => $code, 'category' => PointCategory::Violation->value, 'severity' => PointSeverity::Ringan->value,
        ]);
    }
    PointRule::factory()->create([
        'unit_id' => $unit->id, 'code' => 'P-01', 'category' => PointCategory::Violation->value, 'severity' => PointSeverity::Ringan->value,
    ]);

    (require database_path('migrations/2026_12_02_200002_backfill_default_point_rule_severity.php'))->up();

    $global = PointRule::query()->whereNull('unit_id')->whereIn('code', ['P-01', 'P-02', 'P-03', 'P-04', 'P-05'])->orderBy('code')->pluck('severity', 'code')->map(fn ($s) => $s?->value)->all();
    expect($global)->toBe([
        'P-01' => 'sedang', 'P-02' => 'sedang', 'P-03' => 'ringan', 'P-04' => 'sedang', 'P-05' => 'ringan',
    ])
        ->and(PointRule::query()->where('unit_id', $unit->id)->sole()->severity)->toBe(PointSeverity::Ringan);
});
