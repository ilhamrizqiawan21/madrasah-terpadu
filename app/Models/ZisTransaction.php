<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penerimaan atau penyaluran ZIS (ADR-030 §6). Uangnya entri di Buku Kas Umum dengan pos sistem per kategori.
 *
 * @property int $id
 * @property int $unit_id
 * @property string $kind receipt|distribution
 * @property string $category
 * @property CarbonImmutable $transaction_date
 * @property int $amount
 * @property string $cash_box
 * @property string $party_type
 * @property string $party_name
 * @property string|null $reference_no
 * @property string|null $notes
 * @property int $cash_entry_id
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $recorded_by
 * @property-read Unit $unit
 * @property-read User $recorder
 */
#[Fillable([
    'unit_id', 'kind', 'category', 'transaction_date', 'amount', 'cash_box', 'party_type', 'party_name',
    'reference_no', 'notes', 'cash_entry_id', 'cancelled_at', 'cancel_reason', 'recorded_by',
])]
class ZisTransaction extends Model
{
    public const string RECEIPT = 'receipt';

    public const string DISTRIBUTION = 'distribution';

    public const array CATEGORIES = [
        'infaq' => 'Infaq',
        'shodaqoh' => 'Shodaqoh',
        'zakat_mal' => 'Zakat Mal',
        'zakat_fitrah' => 'Zakat Fitrah',
    ];

    /** Asal dana (muzakki/donatur). */
    public const array DONOR_TYPES = [
        'student' => 'Siswa',
        'guardian' => 'Wali murid',
        'staff' => 'Guru/pegawai',
        'public' => 'Umum',
    ];

    /** Penerima (mustahik): delapan asnaf, plus kegiatan sosial untuk infaq/shodaqoh. */
    public const array RECIPIENT_TYPES = [
        'student_aid' => 'Bantuan siswa dhuafa/yatim',
        'fakir' => 'Fakir',
        'miskin' => 'Miskin',
        'amil' => 'Amil',
        'mualaf' => 'Mualaf',
        'riqab' => 'Riqab',
        'gharimin' => 'Gharimin',
        'fisabilillah' => 'Fisabilillah',
        'ibnu_sabil' => 'Ibnu sabil',
        'social' => 'Kegiatan sosial/dakwah',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['transaction_date' => 'immutable_date', 'cancelled_at' => 'immutable_datetime', 'amount' => 'integer'];
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function systemKey(string $category): string
    {
        return 'zis_'.$category;
    }
}
