<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LessonPeriodKind;
use App\Enums\Role as RoleEnum;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\LessonPeriod;
use App\Models\LessonSchedule;
use App\Models\LessonScheduleTeacher;
use App\Models\StaffProfile;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use App\Models\Unit;
use App\Models\User;
use App\Services\Academic\LessonScheduleService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Data demo Beban Mengajar Guru & honor mengajar (ADR-044) untuk unit MI semester aktif:
 * - jam pelajaran 8 JP/hari (JP 6–8 ditambahkan), target JP/minggu tiap mapel (struktur MI);
 * - guru kelas (PP, B. Indonesia, Matematika, IPA, SBdP) + guru mapel (PAI, Arab, PJOK, B. Daerah),
 *   termasuk 6 guru contoh baru (`guru2.uji`…`guru9.uji`, sandi sama dengan akun uji lain);
 * - jadwal pelajaran penuh tanpa bentrok guru/kelas; gaji pokok & tarif per JP semua guru.
 * Jalankan setelah ReportCardsDemoSeeder (memakai mapel & penugasan MI). Idempoten; menolak produksi.
 */
class TeachingLoadDemoSeeder extends Seeder
{
    /** Target JP per minggu tiap mapel (kode) — struktur kurikulum MI. */
    private const array TARGETS = [
        'QH' => 2, 'AQD' => 2, 'FQH' => 2, 'SKI' => 2, 'PP' => 4, 'BIN' => 6,
        'MTK' => 5, 'IPA' => 4, 'ARB' => 2, 'PJOK' => 3, 'SBDP' => 2, 'BDR' => 2,
    ];

    private const array CLASS_SUBJECTS = ['PP', 'BIN', 'MTK', 'IPA', 'SBDP'];

    /** Guru contoh baru: username => [nama, peran mapel]. */
    private const array NEW_TEACHERS = [
        'guru2.uji' => ['Ust. Hasan Basri, S.Pd', 'class'],
        'guru3.uji' => ['Ustzh. Nur Aini, S.Pd', 'class'],
        'guru4.uji' => ['Ust. Rahmat Hidayat, S.Pd.I', 'class'],
        'guru5.uji' => ['Ustzh. Laila Fitriani, S.Pd.I', 'pai'],
        'guru6.uji' => ['Ust. Zainal Arifin, S.Pd', 'arb'],
        'guru7.uji' => ['Ust. Bayu Saputra, S.Or', 'pjok'],
        'guru8.uji' => ['Ustzh. Halimah Sa\'diyah, S.Pd.I', 'pai'],
        'guru9.uji' => ['Ust. Abdul Ghofur, S.Ag', 'pai'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('TeachingLoadDemoSeeder dilarang berjalan di produksi.');
        }

        $unit = Unit::query()->where('code', 'MI')->firstOrFail();
        $year = AcademicYear::query()->where('is_active', true)->firstOrFail();
        $classrooms = Classroom::query()->where('unit_id', $unit->id)->where('academic_year_id', $year->id)
            ->where('is_active', true)->whereNotNull('homeroom_teacher_id')->orderBy('grade')->orderBy('name')->get();
        $subjects = Subject::query()->where('unit_id', $unit->id)->whereIn('code', array_keys(self::TARGETS))->get()->keyBy('code');
        if ($classrooms->isEmpty() || $subjects->count() < count(self::TARGETS)) {
            throw new RuntimeException('Jalankan ReportCardsDemoSeeder dulu (rombel & mapel MI).');
        }

        $periods = $this->periods($unit);
        $newTeachers = $this->teachers($unit);
        $plan = $this->assignTeachers($classrooms, $subjects->all(), $newTeachers);
        $this->schedule($unit, $classrooms, $plan, $periods);
        $this->salaries($unit);
    }

    /**
     * JP 6–8 + istirahat zuhur, sehingga 8 JP pelajaran per hari.
     *
     * @return list<LessonPeriod>
     */
    private function periods(Unit $unit): array
    {
        foreach ([
            ['JP 6', '10:40', '11:15', 7, LessonPeriodKind::Lesson],
            ['Istirahat Zuhur', '11:15', '11:45', 8, LessonPeriodKind::Break],
            ['JP 7', '11:45', '12:20', 9, LessonPeriodKind::Lesson],
            ['JP 8', '12:20', '12:55', 10, LessonPeriodKind::Lesson],
        ] as [$name, $start, $end, $order, $kind]) {
            LessonPeriod::query()->firstOrCreate(
                ['unit_id' => $unit->id, 'weekday' => null, 'name' => $name],
                ['starts_at' => $start, 'ends_at' => $end, 'sort_order' => $order, 'kind' => $kind, 'is_break' => $kind !== LessonPeriodKind::Lesson],
            );
        }

        return array_values(LessonPeriod::query()->where('unit_id', $unit->id)->whereNull('weekday')
            ->where('kind', LessonPeriodKind::Lesson->value)->orderBy('sort_order')->get()->all());
    }

    /** @return array<string, User> peran ('class'|'pai'|'arb'|'pjok') → daftar guru baru dikelompokkan */
    private function teachers(Unit $unit): array
    {
        $out = [];
        $n = 0;
        foreach (self::NEW_TEACHERS as $username => [$name, $role]) {
            $n++;
            $user = User::query()->firstOrCreate(['username' => $username], [
                'name' => $name, 'phone' => sprintf('0811009000%02d', $n), 'password' => Hash::make('password-uji-lokal'), 'is_active' => true,
            ]);
            $user->syncRoles([RoleEnum::Teacher->value]);
            StaffProfile::query()->updateOrCreate(['user_id' => $user->id], ['unit_id' => $unit->id, 'position' => 'Guru']);
            $out[$username] = $user;
        }

        return $out;
    }

    /**
     * Penugasan semua mapel × kelas: guru kelas untuk mapel umum, guru mapel untuk PAI/Arab/PJOK/B. Daerah.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @param  array<string, Subject>  $subjects
     * @param  array<string, User>  $new
     * @return list<array{classroom: Classroom, subject: Subject, teacher_id: int, jp: int}>
     */
    private function assignTeachers($classrooms, array $subjects, array $new): array
    {
        // Hanya guru yang terdaftar di unit MI (guru RA/TPQ tidak ikut mengajar MI).
        $existing = User::role(RoleEnum::Teacher->value)->whereNotIn('username', array_keys(self::NEW_TEACHERS))
            ->whereHas('staffProfile', fn ($q) => $q->where('unit_id', $classrooms->first()?->unit_id))->orderBy('id')->pluck('id')->all();
        $guruUji = (int) User::query()->where('username', 'guru.uji')->value('id');
        // Guru kelas: guru.uji di 1-A, guru lama lain lalu guru baru 'class' untuk kelas berikutnya.
        $classTeachers = array_values(array_filter(array_unique([$guruUji, ...array_diff($existing, [$guruUji]), ...array_map(fn (User $u): int => $u->id, array_filter($new, fn (User $u, string $k): bool => self::NEW_TEACHERS[$k][1] === 'class', ARRAY_FILTER_USE_BOTH))])));
        // Guru kelas = satu per rombel; guru contoh sisanya menjadi guru mapel (beban ≤ 28 JP agar jadwal tanpa bentrok).
        $classTeachers = array_slice($classTeachers, 0, $classrooms->count());
        $pai = [$new['guru5.uji']->id, $new['guru8.uji']->id, $new['guru9.uji']->id];
        $specialists = ['QH' => $pai, 'AQD' => $pai, 'FQH' => $pai, 'SKI' => $pai, 'ARB' => [$new['guru6.uji']->id], 'BDR' => [$new['guru6.uji']->id], 'PJOK' => [$new['guru7.uji']->id]];

        $plan = [];
        foreach ($classrooms->values() as $i => $classroom) {
            $classTeacher = $classTeachers[$i % count($classTeachers)];
            foreach (self::TARGETS as $code => $jp) {
                $teacher = in_array($code, self::CLASS_SUBJECTS, true)
                    ? $classTeacher
                    : $specialists[$code][$i % count($specialists[$code])];
                TeachingAssignment::query()->updateOrCreate(
                    ['subject_id' => $subjects[$code]->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $classroom->academic_year_id],
                    ['user_id' => $teacher, 'periods_per_week' => $jp],
                );
                $plan[] = ['classroom' => $classroom, 'subject' => $subjects[$code], 'teacher_id' => $teacher, 'jp' => $jp];
            }
        }

        return $plan;
    }

    /**
     * Jadwal tanpa bentrok: tiap sesi ditempatkan di hari berbeda bila bisa (maks. 2 JP mapel sama per hari).
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @param  list<array{classroom: Classroom, subject: Subject, teacher_id: int, jp: int}>  $plan
     * @param  list<LessonPeriod>  $periods
     */
    private function schedule(Unit $unit, $classrooms, array $plan, array $periods): void
    {
        $days = array_keys(app(LessonScheduleService::class)->schoolDays($unit));
        DB::transaction(function () use ($classrooms, $plan, $periods, $days): void {
            $ids = LessonSchedule::query()->whereIn('classroom_id', $classrooms->modelKeys())->pluck('id');
            LessonScheduleTeacher::query()->whereIn('lesson_schedule_id', $ids)->delete();
            LessonSchedule::query()->whereIn('id', $ids)->delete();

            // Susun di memori: grid[kelas]["hari:jp"] = [mapel, guru]; lalu simpan sekaligus.
            /** @var array<int, array<string, array{0: int, 1: int}>> $grid */
            $grid = [];
            /** @var array<string, bool> $teacherBusy */
            $teacherBusy = [];
            /** @var array<string, int> $perDay */
            $perDay = [];
            $slots = [];
            foreach ($days as $day) {
                foreach ($periods as $p) {
                    $slots[] = [$day, $p->id];
                }
            }
            // Closure biasa dengan referensi: arrow fn menyalin $grid saat dibuat dan tidak melihat isian baru.
            $free = function (int $c, int $t, int $day, int $pid) use (&$grid, &$teacherBusy): bool {
                return ! isset($grid[$c]["{$day}:{$pid}"]) && ! isset($teacherBusy["{$t}:{$day}:{$pid}"]);
            };
            $put = function (int $c, int $s, int $t, int $day, int $pid) use (&$grid, &$teacherBusy, &$perDay): void {
                $grid[$c]["{$day}:{$pid}"] = [$s, $t];
                $teacherBusy["{$t}:{$day}:{$pid}"] = true;
                $perDay["{$c}:{$s}:{$day}"] = ($perDay["{$c}:{$s}:{$day}"] ?? 0) + 1;
            };
            $take = function (int $c, int $day, int $pid) use (&$grid, &$teacherBusy, &$perDay): array {
                [$s, $t] = $grid[$c]["{$day}:{$pid}"];
                unset($grid[$c]["{$day}:{$pid}"], $teacherBusy["{$t}:{$day}:{$pid}"]);
                $perDay["{$c}:{$s}:{$day}"]--;

                return [$s, $t];
            };

            $load = [];
            foreach ($plan as $item) {
                $load[$item['teacher_id']] = ($load[$item['teacher_id']] ?? 0) + $item['jp'];
            }
            // Guru dengan beban terbanyak (guru mapel lintas kelas) dijadwalkan lebih dulu.
            usort($plan, fn (array $x, array $y): int => [$load[$y['teacher_id']], $y['jp']] <=> [$load[$x['teacher_id']], $x['jp']]);
            $missing = 0;
            foreach ($plan as $n => $item) {
                $c = $item['classroom']->id;
                $t = $item['teacher_id'];
                $s = $item['subject']->id;
                for ($session = 0; $session < $item['jp']; $session++) {
                    $placed = false;
                    foreach ([1, 2, 3] as $maxPerDay) {
                        foreach ($days as $k => $_) {
                            $day = $days[($k + $session + $n) % count($days)];
                            foreach ($periods as $p) {
                                if ($free($c, $t, $day, $p->id) && ($perDay["{$c}:{$s}:{$day}"] ?? 0) < $maxPerDay) {
                                    $put($c, $s, $t, $day, $p->id);
                                    $placed = true;
                                    break 3;
                                }
                            }
                        }
                    }
                    // Tukar: slot yang gurunya bebas tetapi kelasnya terisi pelajaran lain yang bisa dipindah ke slot kosong kelas.
                    if (! $placed) {
                        foreach ($slots as [$day, $pid]) {
                            if (isset($teacherBusy["{$t}:{$day}:{$pid}"]) || ! isset($grid[$c]["{$day}:{$pid}"])) {
                                continue;
                            }
                            [$s2, $t2] = $grid[$c]["{$day}:{$pid}"];
                            foreach ($slots as [$day2, $pid2]) {
                                if ($free($c, $t2, $day2, $pid2)) {
                                    $take($c, $day, $pid);
                                    $put($c, $s2, $t2, $day2, $pid2);
                                    $put($c, $s, $t, $day, $pid);
                                    $placed = true;
                                    break 2;
                                }
                            }
                        }
                    }
                    $missing += $placed ? 0 : 1;
                }
            }

            foreach ($grid as $c => $cells) {
                foreach ($cells as $key => [$s, $t]) {
                    [$day, $pid] = array_map('intval', explode(':', $key));
                    LessonSchedule::query()->create(['classroom_id' => $c, 'weekday' => $day, 'lesson_period_id' => $pid, 'subject_id' => $s, 'teacher_id' => $t]);
                }
            }
            $this->command?->info("Jadwal MI: {$classrooms->count()} kelas, ".count($plan).' mapel-kelas'.($missing > 0 ? ", {$missing} JP tidak muat" : ', semua JP terjadwal').'.');
        });
    }

    /** Gaji pokok & tarif per JP (honor per jam per bulan) untuk guru yang belum diatur. */
    private function salaries(Unit $unit): void
    {
        StaffProfile::query()->where('unit_id', $unit->id)
            ->whereHas('user', fn ($q) => $q->role(RoleEnum::Teacher->value))
            ->get()
            ->each(function (StaffProfile $p): void {
                $p->update([
                    'base_salary' => $p->base_salary > 0 ? $p->base_salary : 1_250_000,
                    'allowance' => $p->allowance > 0 ? $p->allowance : 150_000,
                    'hourly_rate' => $p->hourly_rate > 0 ? $p->hourly_rate : 20_000,
                ]);
            });
    }
}
