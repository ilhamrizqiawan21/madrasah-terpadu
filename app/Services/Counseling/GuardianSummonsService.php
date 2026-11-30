<?php

declare(strict_types=1);

namespace App\Services\Counseling;

use App\Models\GuardianSummons;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Penerbitan surat panggilan orang tua; nomor urut per tahun: 001/BK/<UNIT>/<tahun>. */
final class GuardianSummonsService
{
    /**
     * @param  array{discipline_followup_id?: int|null, subject: string, meeting_date: string, meeting_time: string, place: string, note?: string|null}  $data
     */
    public function issue(Student $student, array $data, int $issuedBy): GuardianSummons
    {
        $student->loadMissing('unit:id,code');

        return DB::transaction(function () use ($data, $student, $issuedBy): GuardianSummons {
            $yearNo = now('Asia/Makassar')->year;
            $count = GuardianSummons::query()->whereYear('created_at', $yearNo)->lockForUpdate()->count();

            return GuardianSummons::query()->create([
                'student_id' => $student->id,
                'discipline_followup_id' => $data['discipline_followup_id'] ?? null,
                'letter_number' => sprintf('%03d/BK/%s/%d', $count + 1, $student->unit->code ?? 'SKL', $yearNo),
                'subject' => $data['subject'],
                'meeting_at' => CarbonImmutable::parse($data['meeting_date'].' '.$data['meeting_time'], 'Asia/Makassar'),
                'place' => $data['place'],
                'note' => $data['note'] ?? null,
                'issued_by' => $issuedBy,
            ]);
        });
    }
}
