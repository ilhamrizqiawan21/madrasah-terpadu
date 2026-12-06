<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Quran\RubricScorer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Migrasi tahap akademik non-keuangan dari potret aplikasi lama (ADR-064, lanjutan `legacy:migrate`):
 * materi hafalan, setoran tahfidz, presensi harian, ujian (jadwal, bank soal, hasil), tugas, tujuan pembelajaran,
 * dan jadwal pelajaran. Siswa dipetakan lewat NIS, guru lewat nama. Satu transaksi; --dry-run membatalkan.
 *
 * Penerjemahan yang menyusutkan informasi (dicatat di laporan dan di `note`/judul rekaman):
 * - Tahfidz: aplikasi lama hanya menyimpan predikat teks; dikonversi ke jumlah kesalahan setara lewat RubricScorer
 *   (Mutqin→96, Jayyid Jiddan→86, Jayyid→76, Dhaif→60) dan predikat aslinya ditulis di catatan.
 * - Bank soal lama tidak terikat ujian: ditampung di ujian berstatus draf per (mapel, tingkat).
 * - Hasil ujian lama hanya berisi nilai: sesi dan hasil dibuat dengan nilai itu (tanpa jawaban per soal).
 * - Presensi hanya sampai hari ini (log bertanggal masa depan dilewati).
 */
final class LegacyMigrateAcademic extends Command
{
    protected $signature = 'legacy:migrate-academic {dir : Folder potret JSON} {--dry-run : Jalankan lalu batalkan}';

    protected $description = 'Impor tahfidz, presensi, ujian, tugas, dan jadwal pelajaran dari potret aplikasi lama (ADR-064)';

    private const GRADE_ERRORS = ['Mutqin' => 2, 'Jayyid Jiddan' => 7, 'Jayyid' => 12, 'Dhaif' => 20];

    private const DAYS = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6, 'minggu' => 7];

    /** @var array<string, int|string> */
    private array $count = [];

    /** @var list<string> */
    private array $notes = [];

    private string $dir = '';

    private int $actorId = 0;

    private int $yearId = 0;

    /** @var array<string, int> */
    private array $units = [];

    /** @var array<string, int> nis => student id */
    private array $studentByNis = [];

    /** @var array<string, int> lower(name) => user id */
    private array $userByName = [];

    /** @var array<string, int> "unit|nama mapel" => id */
    private array $subjects = [];

    /** @var array<string, int> "unit|nama rombel" => id */
    private array $classrooms = [];

    public function handle(): int
    {
        $this->dir = rtrim((string) $this->argument('dir'), '/');

        DB::beginTransaction();

        try {
            $this->boot();
            $this->materials();
            $this->tahfidz();
            $this->attendance();
            $this->exams();
            $this->assignments();
            $this->objectives();
            $this->lessonSchedules();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error($e->getMessage());
            $this->line($e->getFile().':'.$e->getLine());

            return self::FAILURE;
        }

        foreach ($this->count as $k => $v) {
            $this->line(sprintf('  %-48s %s', $k, $v));
        }
        foreach ($this->notes as $n) {
            $this->warn('  ! '.$n);
        }

        if ($this->option('dry-run')) {
            DB::rollBack();
            $this->warn('DRY RUN: dibatalkan.');
        } else {
            DB::commit();
            $this->info('Selesai, tersimpan.');
        }

        return self::SUCCESS;
    }

    private function bump(string $k, int $by = 1): void
    {
        $this->count[$k] = (int) ($this->count[$k] ?? 0) + $by;
    }

    /** @return list<array<string, mixed>> */
    private function load(string $name): array
    {
        $path = "{$this->dir}/{$name}.json";
        if (! is_file($path)) {
            throw new RuntimeException("Berkas potret tidak ada: {$name}.json");
        }

        /** @var list<array<string, mixed>> $d */
        $d = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        return $d;
    }

    private function boot(): void
    {
        $this->units = array_map('intval', DB::table('units')->pluck('id', 'code')->all());
        $this->actorId = (int) DB::table('users')->where('username', 'dikolaka')->value('id');
        $this->yearId = (int) DB::table('academic_years')->where('is_active', true)->value('id');
        $this->studentByNis = array_map('intval', DB::table('students')->pluck('id', 'nis')->all());
        foreach (DB::table('users')->get(['id', 'name']) as $u) {
            $this->userByName[mb_strtolower(trim((string) $u->name))] ??= (int) $u->id;
        }
        foreach (DB::table('subjects')->get(['id', 'unit_id', 'name']) as $s) {
            $this->subjects[$s->unit_id.'|'.mb_strtolower(trim((string) $s->name))] = (int) $s->id;
        }
        foreach (DB::table('classrooms')->where('academic_year_id', $this->yearId)->get(['id', 'unit_id', 'name']) as $c) {
            $this->classrooms[$c->unit_id.'|'.$c->name] = (int) $c->id;
        }
    }

    private function unitId(string $text): int
    {
        foreach (['TPQ', 'RA', 'MI'] as $code) {
            if (str_starts_with(strtoupper(trim($text)), $code)) {
                return $this->units[$code];
            }
        }

        throw new RuntimeException("Unit tidak dikenali: {$text}");
    }

    private function levelShort(string $level): string
    {
        return trim((string) preg_replace('/^Kelas\s+/i', '', $level));
    }

    private function classroomId(string $unitName, string $level, string $rombel): ?int
    {
        $unit = $this->unitId($unitName);
        $name = str_starts_with(strtoupper(trim($unitName)), 'MI') ? $this->levelShort($level).'-'.trim($rombel) : trim($rombel);

        return $this->classrooms[$unit.'|'.$name] ?? null;
    }

    private function subjectId(int $unit, string $name): ?int
    {
        return $this->subjects[$unit.'|'.mb_strtolower(trim($name))] ?? null;
    }

    private function teacherId(?string $name): ?int
    {
        return $name === null ? null : ($this->userByName[mb_strtolower(trim($name))] ?? null);
    }

    private function stamp(mixed $v): string
    {
        try {
            return $v === null || $v === '' ? now()->toDateTimeString() : CarbonImmutable::parse((string) $v)->toDateTimeString();
        } catch (Throwable) {
            return now()->toDateTimeString();
        }
    }

    private function materials(): void
    {
        $order = 0;
        foreach ($this->load('kesiswaan__master-hadits') as $r) {
            DB::table('memorization_materials')->insert([
                'kind' => 'hadith', 'title' => (string) $r['title'], 'arabic_text' => $r['arabic_text'] ?: null,
                'latin_text' => $r['latin_text'] ?: null, 'translation' => $r['translation'] ?: null,
                'source' => $r['source_book'] ?: null, 'category' => $r['category'] ?: null,
                'sort_order' => (int) ($r['hadith_no'] ?? ++$order), 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('materi hadits');
        }
        foreach ($this->load('kesiswaan__master-doa') as $r) {
            DB::table('memorization_materials')->insert([
                'kind' => 'prayer', 'title' => (string) $r['title'], 'arabic_text' => $r['arabic_text'] ?: null,
                'latin_text' => $r['latin_text'] ?: null, 'translation' => $r['translation'] ?: null,
                'source' => $r['source_ref'] ?: null, 'category' => $r['category'] ?: null,
                'sort_order' => (int) ($r['order_no'] ?? ++$order), 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('materi doa');
        }
    }

    private function norm(string $s): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($s));
    }

    private function tahfidz(): void
    {
        // Ejaan nama surah berbeda antara aplikasi lama dan tabel surah; nomor surah dari master lama adalah penerjemahnya.
        $ayahCount = array_map('intval', DB::table('surahs')->pluck('ayah_count', 'number')->all());
        $surahs = [];
        foreach ($this->load('kesiswaan__master-tahfidz') as $m) {
            $no = (int) $m['surah_no'];
            if (! isset($ayahCount[$no]) || $ayahCount[$no] !== (int) $m['total_verses']) {
                throw new RuntimeException("Master surah lama #{$no} tidak cocok dengan tabel surah (jumlah ayat).");
            }
            $surahs[$this->norm((string) $m['name_latin'])] = [$no, $ayahCount[$no]];
        }

        $version = DB::table('rubric_versions')->orderByDesc('version_number')->first();
        if ($version === null) {
            throw new RuntimeException('Rubrik tahfidz tidak ada.');
        }
        $criteria = array_values(DB::table('rubric_criteria')->where('rubric_version_id', $version->id)->orderBy('sort_order')->get()
            ->map(fn ($c): array => [
                'id' => (int) $c->id, 'mode' => (string) $c->mode, 'weight' => (float) $c->weight,
                'max_score' => (int) $c->max_score, 'deduction_per_error' => (float) $c->deduction_per_error,
                'pass_threshold' => (float) $c->pass_threshold,
            ])->all());
        $scorer = new RubricScorer;
        $unmatchedTeachers = [];

        foreach ($this->load('kesiswaan__tahfidz') as $r) {
            $studentId = $this->studentByNis[(string) $r['nis']] ?? null;
            $surah = $surahs[$this->norm((string) $r['surah_name'])] ?? null;
            if ($studentId === null || $surah === null) {
                $this->bump('tahfidz dilewati (siswa/surah tidak dikenali)');

                continue;
            }
            [$surahNo, $ayahCount] = $surah;
            $from = max(1, (int) $r['verse_start']);
            $to = max($from, (int) $r['verse_end']);
            if ($to > $ayahCount) {
                $to = $ayahCount;
                $from = min($from, $to);
            }

            $gradeLabel = (string) $r['grade'];
            $errors = 20;
            foreach (self::GRADE_ERRORS as $key => $e) {
                if (str_starts_with($gradeLabel, $key) && ($key !== 'Jayyid' || ! str_starts_with($gradeLabel, 'Jayyid Jiddan'))) {
                    $errors = $e;
                    break;
                }
            }
            $inputs = [];
            foreach ($criteria as $c) {
                $inputs[$c['id']] = $errors;
            }
            $scored = $scorer->score($criteria, $inputs, (float) $version->pass_threshold);

            $isTasmi = str_starts_with((string) $r['type'], 'Tasmi');
            $type = str_starts_with((string) $r['type'], 'Ziyadah') ? 'ziyadah' : 'murajaah';
            $teacher = $this->teacherId((string) $r['teacher_name']);
            if ($teacher === null) {
                $unmatchedTeachers[(string) $r['teacher_name']] = true;
                $teacher = $this->actorId;
            }
            $note = trim((string) ($r['notes'] ?? ''));
            $note = trim(($isTasmi ? "Tasmi' ujian. " : '').$note.($note !== '' ? ' ' : '')."[Nilai asal aplikasi lama: {$gradeLabel}]");

            $recordId = DB::table('memorization_records')->insertGetId([
                'student_id' => $studentId, 'teacher_id' => $teacher, 'rubric_version_id' => $version->id,
                'kind' => 'quran', 'type' => $type, 'memorization_material_id' => null,
                'surah_from' => $surahNo, 'ayah_from' => $from, 'surah_to' => $surahNo, 'ayah_to' => $to,
                'scores' => json_encode($inputs), 'final_score' => $scored['final_score'],
                'predicate' => $scored['predicate'], 'passed' => $scored['passed'],
                'note' => $note, 'recorded_on' => substr((string) $r['date'], 0, 10),
                'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->bump("setoran tahfidz ($type)");

            if ($type === 'ziyadah' && $scored['passed']) {
                $rows = [];
                for ($a = $from; $a <= $to; $a++) {
                    $rows[] = ['student_id' => $studentId, 'surah' => $surahNo, 'ayah' => $a, 'first_passed_record_id' => $recordId];
                }
                DB::table('memorized_ayahs')->insertOrIgnore($rows);
            }
        }

        $this->count['ayat hafal tercatat'] = DB::table('memorized_ayahs')->count();
        if ($unmatchedTeachers !== []) {
            $this->notes[] = count($unmatchedTeachers).' nama guru tahfidz tidak cocok dengan pegawai; setoran dicatat atas nama admin.';
        }
    }

    private function attendance(): void
    {
        $today = CarbonImmutable::now('Asia/Makassar')->toDateString();
        foreach ($this->load('absensi__log-presensi-santri') as $r) {
            $date = substr((string) $r['date'], 0, 10);
            if ($date > $today) {
                $this->bump('presensi dilewati (tanggal setelah hari ini)');

                continue;
            }
            $studentId = $this->studentByNis[(string) $r['nis']] ?? null;
            if ($studentId === null) {
                $this->bump('presensi dilewati (siswa tidak dikenali)');

                continue;
            }
            $status = match ((string) $r['status']) {
                'Terlambat' => 'late', 'Izin' => 'excused', 'Sakit' => 'sick',
                default => 'present',
            };
            $time = fn (mixed $t): ?string => ($t === null || $t === '' || $t === '-') ? null : $date.' '.substr((string) $t, 0, 8);
            DB::table('attendance_days')->insertOrIgnore([
                'student_id' => $studentId, 'school_date' => $date, 'status' => $status,
                'checked_in_at' => $time($r['time_in'] ?? null), 'checked_out_at' => $time($r['time_out'] ?? null),
                'decided_by' => $this->actorId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('presensi harian');
        }
    }

    private function exams(): void
    {
        $examMap = [];
        $closedBefore = now();
        $weights = json_encode(['mcq' => 100, 'matching' => 0, 'essay_paper' => 0], JSON_THROW_ON_ERROR);
        $modes = json_encode(['lab', 'tablet', 'phone'], JSON_THROW_ON_ERROR);

        foreach ($this->load('elearning__jadwal-ujian') as $r) {
            $unit = $this->unitId((string) $r['unit_name']);
            $subject = $this->subjectId($unit, (string) $r['subject_name']);
            $classroom = $this->classroomId((string) $r['unit_name'], (string) $r['level_name'], (string) $r['rombel_name']);
            if ($subject === null || $classroom === null) {
                $this->bump('ujian dilewati (mapel/rombel tidak dikenali)');

                continue;
            }
            $opens = CarbonImmutable::parse($this->stamp($r['start_time']));
            $duration = max(1, (int) ($r['duration'] ?? 60));
            $closes = $r['end_time'] ? CarbonImmutable::parse($this->stamp($r['end_time'])) : $opens->addMinutes($duration);
            if ($closes->lessThanOrEqualTo($opens)) {
                $closes = $opens->addMinutes($duration);
            }
            $examMap[(int) $r['id']] = [
                'id' => DB::table('exams')->insertGetId([
                    'exam_period_id' => null, 'subject_id' => $subject, 'title' => (string) $r['exam_name'],
                    'grade' => mb_substr($this->levelShort((string) $r['level_name']), 0, 10),
                    'classroom_ids' => json_encode([$classroom]), 'opens_at' => $opens, 'closes_at' => $closes,
                    'duration_minutes' => $duration, 'shuffle_questions' => false, 'shuffle_options' => false,
                    'weights' => $weights, 'violation_limit' => max(1, (int) ($r['max_violations'] ?? 3)),
                    'device_modes' => $modes, 'show_result_to_guardian' => false,
                    'status' => $closes->lessThan($closedBefore) ? 'finished' : 'scheduled',
                    'created_by' => $this->actorId,
                    'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
                ]),
                'duration' => $duration,
            ];
            $this->bump('ujian (jadwal)');
        }

        $this->questionBank($weights, $modes);

        foreach ($this->load('elearning__hasil-ujian') as $r) {
            $exam = $examMap[(int) $r['exam_id']] ?? null;
            $studentId = $this->studentByNis[(string) $r['nis']] ?? null;
            if ($exam === null || $studentId === null) {
                $this->bump('hasil ujian dilewati (ujian/siswa tidak dikenali)');

                continue;
            }
            if (DB::table('exam_sessions')->where(['exam_id' => $exam['id'], 'student_id' => $studentId])->exists()) {
                $this->bump('hasil ujian dilewati (ganda)');

                continue;
            }
            $started = CarbonImmutable::parse($this->stamp($r['created_at']));
            $sessionId = DB::table('exam_sessions')->insertGetId([
                'exam_id' => $exam['id'], 'student_id' => $studentId, 'started_at' => $started,
                'deadline_at' => $started->addMinutes($exam['duration']), 'extra_minutes' => 0,
                'status' => ! empty($r['is_locked']) ? 'locked' : 'submitted', 'device_type' => 'lab',
                'device_token' => Str::random(40), 'shuffle_seed' => random_int(1, 2147483646),
                'created_at' => $started, 'updated_at' => now(),
            ]);
            $score = round((float) ($r['score'] ?? 0), 2);
            DB::table('exam_results')->insert([
                'exam_session_id' => $sessionId, 'auto_points' => (int) round($score), 'essay_points' => 0,
                'max_points' => 100, 'score' => $score, 'status' => 'final',
                'computed_at' => $this->stamp($r['updated_at']), 'created_at' => $started, 'updated_at' => now(),
            ]);
            $this->bump('hasil ujian (sesi + nilai)');
        }
    }

    private function questionBank(string $weights, string $modes): void
    {
        $banks = [];
        $order = [];
        foreach ($this->load('elearning__bank-soal') as $q) {
            $unit = $this->unitId((string) $q['unit_name']);
            $subject = $this->subjectId($unit, (string) $q['subject_name']);
            if ($subject === null) {
                $this->bump('soal dilewati (mapel tidak dikenali)');

                continue;
            }
            $level = $this->levelShort((string) $q['level_name']);
            $key = $subject.'|'.$level;
            if (! isset($banks[$key])) {
                $rooms = DB::table('classrooms')->where('unit_id', $unit)->where('academic_year_id', $this->yearId)->where('grade', mb_substr($level, 0, 10))->pluck('id')->map(fn ($v): int => (int) $v)->all();
                $banks[$key] = DB::table('exams')->insertGetId([
                    'subject_id' => $subject, 'title' => 'Bank Soal (arsip aplikasi lama): '.$q['subject_name'].' '.$q['level_name'],
                    'grade' => mb_substr($level, 0, 10), 'classroom_ids' => json_encode($rooms),
                    'opens_at' => now(), 'closes_at' => now()->addDay(), 'duration_minutes' => 60,
                    'shuffle_questions' => false, 'shuffle_options' => false, 'weights' => $weights,
                    'violation_limit' => 3, 'device_modes' => $modes, 'show_result_to_guardian' => false,
                    'status' => 'draft', 'created_by' => $this->actorId, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->bump('ujian draf penampung bank soal');
            }

            $isEssay = (string) $q['type'] === 'essay';
            $body = (string) $q['question'];
            $imagePath = null;
            if (! empty($q['question_image'])) {
                $src = $this->dir.'/images/'.basename((string) $q['question_image']);
                if (is_file($src)) {
                    $imagePath = 'exam-questions/legacy-'.basename($src);
                    Storage::disk('local')->put($imagePath, (string) file_get_contents($src));
                    $this->bump('gambar soal');
                } else {
                    $this->bump('gambar soal hilang di sumber');
                }
            }

            $order[$key] = ($order[$key] ?? 0) + 1;
            $optionTexts = [];
            if (! $isEssay) {
                $decoded = json_decode((string) $q['options'], true);
                $optionTexts = is_array($decoded) ? array_values($decoded) : [];
            }
            $labels = range('A', 'Z');
            $correct = null;
            foreach ($optionTexts as $i => $text) {
                if (trim((string) $text) === trim((string) ($q['correct_answer'] ?? ''))) {
                    $correct = $labels[$i];
                    break;
                }
            }
            if (! $isEssay && $correct === null) {
                $this->bump('soal pilihan ganda tanpa kunci yang cocok');
            }

            $questionId = DB::table('exam_questions')->insertGetId([
                'exam_id' => $banks[$key], 'type' => $isEssay ? 'essay_paper' : 'mcq', 'body' => $body,
                'is_rtl' => (bool) preg_match('/\p{Arabic}{4,}/u', $body), 'image_path' => $imagePath,
                'sort_order' => $order[$key], 'answer_key' => $isEssay || $correct === null ? null : json_encode(['correct' => $correct]),
                'created_at' => $this->stamp($q['created_at']), 'updated_at' => now(),
            ]);
            foreach ($optionTexts as $i => $text) {
                DB::table('exam_question_options')->insert([
                    'exam_question_id' => $questionId, 'label' => $labels[$i], 'body' => (string) $text,
                    'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $this->bump('soal bank');
        }
    }

    private function assignments(): void
    {
        foreach ($this->load('elearning__tugas') as $r) {
            $unit = $this->unitId((string) $r['unit_name']);
            $subject = $this->subjectId($unit, (string) $r['subject_name']);
            $classroom = $this->classroomId((string) $r['unit_name'], (string) $r['level_name'], (string) ($r['rombel_name'] ?? ''));
            if ($classroom === null) {
                $classroom = $this->guessClassroomByLevel($unit, (string) $r['level_name']);
            }
            if ($subject === null || $classroom === null) {
                $this->bump('tugas dilewati (mapel/rombel tidak dikenali)');

                continue;
            }
            DB::table('assignments')->insert([
                'subject_id' => $subject, 'classroom_id' => $classroom, 'teacher_id' => $this->actorId,
                'title' => (string) $r['title'], 'description' => $r['description'] ?: null,
                'due_at' => $this->stamp($r['due_date']), 'created_at' => $this->stamp($r['created_at']), 'updated_at' => now(),
            ]);
            $this->bump('tugas');
        }
    }

    private function guessClassroomByLevel(int $unit, string $level): ?int
    {
        $short = mb_substr($this->levelShort($level), 0, 10);
        $ids = DB::table('classrooms')->where('unit_id', $unit)->where('academic_year_id', $this->yearId)->where('grade', $short)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }

    private function objectives(): void
    {
        foreach ($this->load('akademik__tujuan-pembelajaran') as $r) {
            $unit = $this->unitId((string) $r['unit_name']);
            $subject = $this->subjectId($unit, (string) $r['subject_name']);
            if ($subject === null) {
                $this->bump('tujuan pembelajaran dilewati (mapel tidak dikenali)');

                continue;
            }
            DB::table('learning_objectives')->insert([
                'subject_id' => $subject, 'grade' => mb_substr($this->levelShort((string) $r['level_name']), 0, 10),
                'code' => mb_substr((string) $r['code'], 0, 30), 'description' => (string) $r['description'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('tujuan pembelajaran');
        }
    }

    private function lessonSchedules(): void
    {
        $periods = [];
        foreach (DB::table('lesson_periods')->whereNull('weekday')->get(['id', 'unit_id', 'starts_at', 'ends_at']) as $p) {
            $periods[$p->unit_id.'|'.substr((string) $p->starts_at, 0, 5).'|'.substr((string) $p->ends_at, 0, 5)] = (int) $p->id;
        }
        $rooms = array_map('intval', DB::table('rooms')->pluck('id', 'name')->all());

        foreach ($this->load('akademik__jadwal-pelajaran') as $r) {
            $weekday = self::DAYS[mb_strtolower((string) $r['day'])] ?? null;
            $classroom = null;
            $unit = null;
            foreach (['MI', 'RA', 'TPQ'] as $code) {
                $c = $this->classroomIdByCode($code, (string) $r['level_name'], (string) $r['rombel_name']);
                if ($c !== null) {
                    $classroom = $c;
                    $unit = $this->units[$code];
                    break;
                }
            }
            $teacher = $this->teacherId((string) $r['teacher_name']);
            $subject = $unit === null ? null : $this->subjectId($unit, (string) $r['subject_name']);
            $period = $unit === null ? null : ($periods[$unit.'|'.substr((string) $r['time_start'], 0, 5).'|'.substr((string) $r['time_end'], 0, 5)] ?? null);
            if ($weekday === null || $classroom === null || $teacher === null || $subject === null || $period === null) {
                $this->bump('jadwal dilewati (rombel/guru/mapel/jam tidak dikenali)');

                continue;
            }
            $exists = DB::table('lesson_schedules')->where(['classroom_id' => $classroom, 'weekday' => $weekday, 'lesson_period_id' => $period])->exists();
            $busy = DB::table('lesson_schedule_teachers')->where(['user_id' => $teacher, 'weekday' => $weekday, 'lesson_period_id' => $period])->exists();
            if ($exists || $busy) {
                $this->bump('jadwal dilewati (bentrok di sumber)');

                continue;
            }
            $id = DB::table('lesson_schedules')->insertGetId([
                'classroom_id' => $classroom, 'weekday' => $weekday, 'lesson_period_id' => $period,
                'subject_id' => $subject, 'teacher_id' => $teacher, 'room_id' => $rooms[(string) $r['room_name']] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('lesson_schedule_teachers')->insert([
                'lesson_schedule_id' => $id, 'user_id' => $teacher, 'weekday' => $weekday, 'lesson_period_id' => $period,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->bump('jadwal pelajaran');
        }
    }

    private function classroomIdByCode(string $code, string $level, string $rombel): ?int
    {
        $name = $code === 'MI' ? $this->levelShort($level).'-'.trim($rombel) : trim($rombel);

        return $this->classrooms[$this->units[$code].'|'.$name] ?? null;
    }
}
