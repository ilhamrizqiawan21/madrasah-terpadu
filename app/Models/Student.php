<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\StudentFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Siswa. Ditulis hanya lewat App\Services\Students\StudentService.
 * Siswa tidak dihapus dari UI; statusnya diubah (nonaktif, lulus, pindah).
 *
 * @property int $id
 * @property int $unit_id
 * @property string $nis
 * @property string|null $nisn
 * @property string|null $family_card_number
 * @property string|null $religion
 * @property string|null $father_name
 * @property string|null $father_occupation
 * @property string|null $mother_name
 * @property string|null $mother_occupation
 * @property string $name
 * @property string|null $nickname
 * @property Gender $gender
 * @property string|null $birth_place
 * @property CarbonImmutable|null $birth_date
 * @property string|null $address
 * @property string|null $photo_path
 * @property StudentStatus $status
 * @property CarbonImmutable|null $welcome_seen_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Unit $unit
 * @property-read Collection<int, Enrollment> $enrollments
 * @property-read Collection<int, Guardian> $guardians
 * @property-read Collection<int, Guardian> $primaryGuardians
 */
#[Fillable([
    'unit_id', 'nis', 'nisn', 'name', 'nickname', 'gender',
    'birth_place', 'birth_date', 'address', 'photo_path', 'status', 'family_card_number', 'religion', 'father_name', 'father_occupation', 'mother_name', 'mother_occupation'])]
class Student extends Model implements AuthenticatableContract
{
    use Authenticatable;

    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @return HasOne<StudentExamPin, $this>
     */
    public function examPin(): HasOne
    {
        return $this->hasOne(StudentExamPin::class);
    }

    public function getAuthPassword(): string
    {
        return $this->examPin->pin_hash ?? '';
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'status' => StudentStatus::class,
            'birth_date' => 'immutable_date',
            'welcome_seen_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return HasMany<Enrollment, $this>
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * @return BelongsToMany<Guardian, $this, GuardianStudent, 'link'>
     */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)
            ->using(GuardianStudent::class)
            ->as('link')
            ->withPivot(['id', 'relation', 'is_primary']);
    }

    /**
     * Wali utama (paling banyak satu). Dipakai kolom Wali di daftar siswa dan login NIS.
     *
     * @return BelongsToMany<Guardian, $this, GuardianStudent, 'link'>
     */
    public function primaryGuardians(): BelongsToMany
    {
        return $this->guardians()->wherePivot('is_primary', true);
    }

    /**
     * @return HasMany<StudentCard, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(StudentCard::class);
    }

    /**
     * Kartu aktif (bisa satu QR dan satu RFID sekaligus, ADR-038).
     *
     * @return HasMany<StudentCard, $this>
     */
    public function activeCards(): HasMany
    {
        return $this->hasMany(StudentCard::class)->whereNull('revoked_at');
    }
}
