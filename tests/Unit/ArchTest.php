<?php

declare(strict_types=1);

arch('tidak ada fungsi debug dd, dump, atau ray')
    ->expect(['dd', 'dump', 'ray'])
    ->not->toBeUsed();

arch('domain tidak bergantung pada http atau facade database')
    ->expect('App\Domain')
    ->not->toUse([
        'Illuminate\Http',
        'Illuminate\Support\Facades\DB',
    ]);

arch('controller tidak memakai facade database secara langsung')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('model tidak bergantung pada service')
    ->expect('App\Models')
    ->not->toUse('App\Services');

arch('semua kelas di app menggunakan strict types')
    ->expect('App')
    ->toUseStrictTypes();

test('relasi student() model hanya lewat trait BelongsToStudent / BelongsToExistingStudent (ADR-042)', function (): void {
    // Relasi yang disalin manual menyembunyikan siswa terhapus, sehingga riwayatnya 500 (`->student->name` dari null).
    $offenders = [];
    foreach (glob(dirname(__DIR__, 2).'/app/Models/*.php') ?: [] as $file) {
        if (preg_match('/function student\(\)/', (string) file_get_contents($file)) === 1) {
            $offenders[] = basename($file);
        }
    }

    expect($offenders)->toBe([]);
});
