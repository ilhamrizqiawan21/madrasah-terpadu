<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Student;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catatan riwayat milik seorang siswa (tagihan, pembayaran, presensi, poin, nilai, ...).
 *
 * Siswa dihapus dengan soft delete dan riwayatnya tetap tersimpan (ADR-042), jadi relasi
 * `student` ikut memuat siswa yang sudah dihapus. Tanpa ini setiap daftar/kuitansi yang
 * memuat riwayat siswa terhapus membaca `$row->student->name` dari null (galat 500).
 *
 * Akibatnya `whereHas('student', ...)` juga mencakup siswa terhapus. Saring dengan
 * `whereHas('student', fn ($q) => $q->whereNull('students.deleted_at'))` bila memang
 * hanya siswa yang masih ada yang boleh tampil.
 *
 * Keanggotaan yang masih berlaku (rombel, ekskul, asrama, ...) memakai
 * {@see BelongsToExistingStudent}.
 */
trait BelongsToStudent
{
    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
