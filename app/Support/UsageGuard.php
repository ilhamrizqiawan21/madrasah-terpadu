<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Pemeriksa "sudah dipakai" untuk tombol Hapus data master (ADR-083).
 *
 * Daftar tabel ditulis eksplisit per entitas; jangan mengandalkan FK karena sebagian
 * memakai cascadeOnDelete. Tes skema memastikan kolom penaut baru masuk daftar.
 */
final class UsageGuard
{
    /**
     * Rombel: tabel → kolom penaut. `report_kktp_defaults` dsb. tidak ada di sini karena
     * bukan riwayat; hanya penaut yang menyimpan data siswa/mengajar.
     */
    public const array CLASSROOM = [
        'enrollments' => 'classroom_id',
        'teaching_assignments' => 'classroom_id',
        'character_reviews' => 'classroom_id',
        'lesson_schedules' => 'classroom_id',
        'subject_attendances' => 'classroom_id',
        'promotion_submissions' => 'classroom_id',
        'promotion_decisions' => 'classroom_id',
        'class_cleanliness_scores' => 'classroom_id',
        'class_cleanliness_awards' => 'classroom_id',
        'report_homeroom_records' => 'classroom_id',
        'report_locks' => 'classroom_id',
        'teaching_sessions' => 'classroom_id',
        'assignments' => 'classroom_id',
    ];

    /** Mapel: `report_kktp_defaults` (pengaturan KKTP) ikut terhapus lewat cascade, bukan pemakaian. */
    public const array SUBJECT = [
        'teaching_assignments' => 'subject_id',
        'lesson_schedules' => 'subject_id',
        'learning_objectives' => 'subject_id',
        'subject_attendances' => 'subject_id',
        'exams' => 'subject_id',
        'teaching_sessions' => 'subject_id',
        'assignments' => 'subject_id',
    ];

    /**
     * ID (dari daftar yang diberikan) yang dirujuk salah satu tabel.
     *
     * @param  array<string, string>  $tables  tabel → kolom
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    public static function usedIds(array $tables, array $ids): array
    {
        $used = [];
        foreach ($tables as $table => $column) {
            $remaining = array_values(array_filter($ids, fn (int $id): bool => ! isset($used[$id])));
            if ($remaining === []) {
                break;
            }

            DB::table($table)->whereIn($column, $remaining)->distinct()->pluck($column)
                ->each(function (mixed $id) use (&$used): void {
                    $used[(int) $id] = true;
                });
        }

        return $used;
    }

    /**
     * @param  array<string, string>  $tables
     */
    public static function isUsed(array $tables, int $id): bool
    {
        return self::usedIds($tables, [$id]) !== [];
    }

    /**
     * Rombel yang dipilih sebagai sasaran ujian CBT (`exams.classroom_ids`, JSON).
     *
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    public static function examTargetedClassroomIds(array $ids): array
    {
        $used = [];
        if ($ids === []) {
            return $used;
        }

        DB::table('exams')->whereNotNull('classroom_ids')->pluck('classroom_ids')
            ->each(function (mixed $json) use (&$used, $ids): void {
                $decoded = is_string($json) ? json_decode($json, true) : null;
                foreach (is_array($decoded) ? $decoded : [] as $id) {
                    if (is_numeric($id) && in_array((int) $id, $ids, true)) {
                        $used[(int) $id] = true;
                    }
                }
            });

        return $used;
    }
}
