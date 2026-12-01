<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Keanggotaan/status yang masih berlaku milik seorang siswa (rombel, ekskul, asrama,
 * antar-jemput, kartu presensi).
 *
 * Baris milik siswa yang sudah dihapus (soft delete, ADR-042) disembunyikan lewat global
 * scope, agar daftar tidak memuat siswa yang relasinya null dan kartu siswa terhapus tidak
 * dikenali lagi. Datanya tetap tersimpan; siswa yang dipulihkan otomatis muncul kembali.
 * Lewati dengan `withoutGlobalScope(self::SCOPE_EXISTING_STUDENT)` bila butuh semua baris.
 */
trait BelongsToExistingStudent
{
    public const string SCOPE_EXISTING_STUDENT = 'existing_student';

    public static function bootBelongsToExistingStudent(): void
    {
        static::addGlobalScope(self::SCOPE_EXISTING_STUDENT, fn (Builder $query) => $query->whereHas('student'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
