<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Enums\BehaviorRecordStatus;
use App\Enums\Gender;
use App\Enums\MemorizationKind;
use App\Enums\PointAccount;
use App\Enums\PointCategory;
use App\Enums\Role as RoleEnum;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\BehaviorRecord;
use App\Models\BoardingPass;
use App\Models\CanteenVoucher;
use App\Models\DisciplineFollowup;
use App\Models\DisciplineThreshold;
use App\Models\DormitoryPlacement;
use App\Models\DormitoryRoom;
use App\Models\HabitItem;
use App\Models\HabitLog;
use App\Models\MemorizationMaterial;
use App\Models\MemorizationRecord;
use App\Models\MemorizationTarget;
use App\Models\MemorizedAyah;
use App\Models\PibChapter;
use App\Models\PibMaterial;
use App\Models\PibScore;
use App\Models\PibSubchapter;
use App\Models\PointEntry;
use App\Models\PointRule;
use App\Models\RewardOffer;
use App\Models\RewardRedemption;
use App\Models\RubricVersion;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

class StudentAffairsAndDormitoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $mi = Unit::query()->where('code', 'MI')->firstOrFail();
        $activeYear = AcademicYear::query()->where('is_active', true)->firstOrFail();

        $admin = User::query()->where('username', 'admin.uji')->first()
            ?? User::role(RoleEnum::Admin->value)->orderBy('id')->firstOrFail();
        $bk = User::query()->where('username', 'bk.uji')->first() ?? $admin;
        $teacher = User::query()->where('username', 'guru.uji')->first() ?? $admin;

        $students = Student::query()
            ->where('unit_id', $mi->id)
            ->where('status', StudentStatus::Active)
            ->orderBy('id')
            ->limit(25)
            ->get();

        if ($students->isEmpty()) {
            return;
        }

        // 1. BK: Catatan Perilaku, Poin, Ambang & Tindak Lanjut, Reward & Voucher
        $this->seedBehaviorAndRewards($mi, $activeYear, $students, $bk);

        // 2. Mutabaah Harian
        $this->seedHabits($mi, $students, $teacher);

        // 3. Hafalan Qur'an, Hadits, Doa, Target & PIB
        $this->seedQuranAndPib($mi, $activeYear, $students, $teacher);

        // 4. Asrama & Izin Pulang Asrama
        $this->seedDormitoryAndBoardingPasses($mi, $students, $admin);
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedBehaviorAndRewards(Unit $mi, AcademicYear $year, Collection $students, User $bk): void
    {
        $violationRule = PointRule::query()->where('category', PointCategory::Violation)->first();
        $lateRule = PointRule::query()->where('code', 'P-03')->first() ?? $violationRule;
        $goodRule = PointRule::query()->where('category', PointCategory::GoodDeed)->first();
        $achieveRule = PointRule::query()->where('category', PointCategory::Achievement)->first() ?? $goodRule;

        $today = CarbonImmutable::now('Asia/Makassar');

        if ($violationRule !== null && $goodRule !== null && $lateRule !== null && $achieveRule !== null) {
            foreach ($students->take(15) as $idx => $student) {
                $entries = [
                    [$goodRule, PointCategory::GoodDeed, PointAccount::Merit, 15, $today->subDays(($idx % 5) + 1), 'Membantu merapikan mushola setelah sholat Dzuhur'],
                    [$achieveRule, PointCategory::Achievement, PointAccount::Merit, 20, $today->subDays(($idx % 4) + 2), 'Aktif dan berprestasi dalam kegiatan kelas'],
                ];

                if ($idx % 3 === 0) {
                    $entries[] = [$lateRule, PointCategory::Violation, PointAccount::Violation, 10, $today->subDays($idx % 6), 'Terlambat hadir apel pagi'];
                }
                if ($idx === 0 || $idx === 3) {
                    $entries[] = [$violationRule, PointCategory::Violation, PointAccount::Violation, 20, $today->subDays(2), 'Tidak membawa perlengkapan ibadah'];
                }

                foreach ($entries as $eIdx => [$rule, $cat, $acc, $pts, $date, $note]) {
                    $idemKey = "demo-bk-{$student->id}-{$year->id}-{$eIdx}";
                    if (PointEntry::query()->where('idempotency_key', $idemKey)->exists()) {
                        continue;
                    }

                    $record = BehaviorRecord::query()->create([
                        'student_id' => $student->id,
                        'academic_year_id' => $year->id,
                        'point_rule_id' => $rule->id,
                        'category' => $cat,
                        'points' => $pts,
                        'occurred_on' => $date->toDateString(),
                        'note' => $note,
                        'recorded_by' => $bk->id,
                        'status' => BehaviorRecordStatus::Active,
                    ]);

                    $lastBalance = (int) PointEntry::query()
                        ->where('student_id', $student->id)
                        ->where('academic_year_id', $year->id)
                        ->where('account', $acc)
                        ->orderByDesc('id')
                        ->value('balance_after');

                    PointEntry::query()->create([
                        'student_id' => $student->id,
                        'academic_year_id' => $year->id,
                        'account' => $acc,
                        'delta' => $pts,
                        'balance_after' => $lastBalance + $pts,
                        'source_type' => BehaviorRecord::class,
                        'source_id' => $record->id,
                        'idempotency_key' => $idemKey,
                        'created_at' => $date,
                    ]);
                }
            }
        }

        // Ambang batas & tindak lanjut BK
        $t1 = DisciplineThreshold::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'points' => 25],
            ['action_name' => 'Pembinaan Wali Kelas & Surat Peringatan 1', 'notify_guardian' => true, 'is_active' => true],
        );
        DisciplineThreshold::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'points' => 50],
            ['action_name' => 'Panggilan Orang Tua & Konseling BK', 'notify_guardian' => true, 'is_active' => true],
        );

        foreach ($students->take(2) as $idx => $student) {
            DisciplineFollowup::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'academic_year_id' => $year->id,
                    'discipline_threshold_id' => $t1->id,
                ],
                [
                    'triggered_at' => $today->subDays(2),
                    'status' => $idx === 0 ? 'open' : 'done',
                    'done_by' => $idx === 1 ? $bk->id : null,
                    'done_at' => $idx === 1 ? $today->subDay() : null,
                    'note' => $idx === 1 ? 'Sudah dilakukan pembinaan bersama orang tua.' : null,
                ],
            );
        }

        // Penawaran Reward & Voucher Kantin
        $offer1 = RewardOffer::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Voucher Jajan Kantin Rp 5.000'],
            [
                'cost_points' => 15,
                'voucher_amount' => 5_000,
                'voucher_valid_days' => 30,
                'stock' => 50,
                'is_active' => true,
                'redeem_at_canteen' => true,
                'min_balance' => 15,
            ],
        );
        $offer2 = RewardOffer::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Voucher Jajan Kantin Rp 10.000'],
            [
                'cost_points' => 25,
                'voucher_amount' => 10_000,
                'voucher_valid_days' => 30,
                'stock' => 30,
                'is_active' => true,
                'redeem_at_canteen' => true,
                'min_balance' => 25,
            ],
        );

        foreach ($students->take(3) as $idx => $student) {
            if (RewardRedemption::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->exists()) {
                continue;
            }
            $offer = $idx === 0 ? $offer2 : $offer1;
            $redemption = RewardRedemption::query()->create([
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'reward_offer_id' => $offer->id,
                'cost_points' => $offer->cost_points,
                'voucher_amount' => $offer->voucher_amount,
                'requested_by' => $bk->id,
                'status' => $idx < 2 ? 'approved' : 'pending',
                'decided_by' => $idx < 2 ? $bk->id : null,
                'decided_at' => $idx < 2 ? $today->subDay() : null,
                'decision_note' => $idx < 2 ? 'Disetujui atas sikap teladan.' : null,
            ]);

            if ($idx < 2) {
                CanteenVoucher::query()->create([
                    'student_id' => $student->id,
                    'reward_redemption_id' => $redemption->id,
                    'amount' => $offer->voucher_amount,
                    'remaining' => $offer->voucher_amount,
                    'expires_on' => $today->addDays(30)->toDateString(),
                    'created_at' => $today->subDay(),
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedHabits(Unit $mi, Collection $students, User $teacher): void
    {
        $items = HabitItem::query()->where('is_active', true)->orderBy('sort_order')->get();
        if ($items->isEmpty()) {
            return;
        }

        $today = CarbonImmutable::now('Asia/Makassar');
        foreach ($students->take(12) as $sIdx => $student) {
            for ($d = 0; $d < 7; $d++) {
                $day = $today->subDays($d);
                foreach ($items as $iIdx => $item) {
                    $done = (($sIdx + $d + $iIdx) % 5) !== 0;
                    $verified = $d > 0;

                    HabitLog::query()->firstOrCreate(
                        [
                            'student_id' => $student->id,
                            'habit_item_id' => $item->id,
                            'log_date' => $day->toDateString(),
                        ],
                        [
                            'done' => $done,
                            'submitted_by' => $teacher->id,
                            'submitted_at' => $day->setTime(20, 0),
                            'verification' => $verified ? 'verified' : 'pending',
                            'verified_by' => $verified ? $teacher->id : null,
                            'verified_at' => $verified ? $day->addDay()->setTime(8, 0) : null,
                        ],
                    );
                }
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedQuranAndPib(Unit $mi, AcademicYear $year, Collection $students, User $teacher): void
    {
        $rubricVersion = RubricVersion::query()->orderBy('id')->first();
        if ($rubricVersion === null) {
            return;
        }

        // Daftar Hadits & Doa
        $hadiths = [
            ['Hadits Niat', 'إِنَّمَا الْأَعْمَالُ بِالنِّيَّاتِ', 'Sesungguhnya setiap amal tergantung pada niatnya.', 'HR. Bukhari & Muslim'],
            ['Hadits Kebersihan', 'الطُّهُورُ شَطْرُ الْإِيمَانِ', 'Kesucian itu sebagian dari iman.', 'HR. Muslim'],
            ['Hadits Senyum Sedekah', 'تَبَسُّمُكَ فِي وَجْهِ أَخِيكَ صَدَقَةٌ', 'Senyummu di hadapan saudaramu adalah sedekah.', 'HR. Tirmidzi'],
            ['Hadits Kasih Sayang', 'مَنْ لَا يَرْحَمْ لَا يُرْحَمْ', 'Barang siapa tidak menyayangi, maka ia tidak akan disayangi.', 'HR. Bukhari & Muslim'],
        ];
        $hadithModels = [];
        foreach ($hadiths as $idx => [$title, $arab, $trans, $src]) {
            $hadithModels[] = MemorizationMaterial::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'kind' => MemorizationKind::Hadith->value, 'title' => $title],
                [
                    'arabic_text' => $arab,
                    'translation' => $trans,
                    'source' => $src,
                    'sort_order' => $idx + 1,
                    'is_active' => true,
                ],
            );
        }

        $prayers = [
            ['Doa Sebelum Belajar', 'رَبِّ زِدْنِي عِلْمًا وَارْزُقْنِي فَهْمًا', 'Ya Allah, tambahkanlah aku ilmu dan berilah aku rezeki pemahaman.', 'Doa Harian'],
            ['Doa Kedua Orang Tua', 'رَبِّ اغْفِرْ لِي وَلِوَالِدَيَّ وَارْحَمْهُمَا كَمَا رَبَّيَانِي صَغِيرًا', 'Ya Tuhanku, ampunilah aku dan kedua orang tuaku, sayangilah mereka sebagaimana mereka mendidikku di waktu kecil.', 'QS. Al-Isra: 24'],
            ['Doa Sebelum Makan', 'اَللّٰهُمَّ بَارِكْ لَنَا فِيْمَا رَزَقْتَنَا وَقِنَا عَذَابَ النَّارِ', 'Ya Allah, berkahilah kami dalam rezeki yang Engkau berikan dan peliharalah kami dari siksa neraka.', 'Doa Harian'],
            ['Doa Keluar Rumah', 'بِسْمِ اللّٰهِ تَوَكَّلْتُ عَلَى اللّٰهِ لَا حَوْلَ وَلَا قُوَّةَ إِلَّا بِاللّٰهِ', 'Dengan nama Allah, aku bertawakkal kepada Allah, tiada daya dan kekuatan kecuali dengan pertolongan Allah.', 'HR. Abu Dawud'],
        ];
        $prayerModels = [];
        foreach ($prayers as $idx => [$title, $arab, $trans, $src]) {
            $prayerModels[] = MemorizationMaterial::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'kind' => MemorizationKind::Prayer->value, 'title' => $title],
                [
                    'arabic_text' => $arab,
                    'translation' => $trans,
                    'source' => $src,
                    'sort_order' => $idx + 1,
                    'is_active' => true,
                ],
            );
        }

        // Target Hafalan
        MemorizationTarget::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'grade' => '1', 'academic_year_id' => $year->id, 'kind' => MemorizationKind::Quran->value],
            [
                'title' => 'Target Tahfidz Kelas 1: An-Nas s.d. Ad-Dhuha',
                // Bentuk baku target: satu surah per baris (Ad-Dhuha 93 s.d. An-Nas 114).
                'ranges' => (new MemorizationTarget(['ranges' => [['surah_from' => 93, 'ayah_from' => 1, 'surah_to' => 114, 'ayah_to' => 6]]]))->ayahRanges(),
                'is_active' => true,
            ],
        );
        MemorizationTarget::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'grade' => '1', 'academic_year_id' => $year->id, 'kind' => MemorizationKind::Hadith->value],
            [
                'title' => 'Target Hadits Pilihan Kelas 1',
                'material_ids' => array_map(fn ($m) => $m->id, $hadithModels),
                'is_active' => true,
            ],
        );

        // Setoran Tahfidz, Hadits, Doa
        $today = CarbonImmutable::now('Asia/Makassar');
        $surahsToSeed = [114, 113, 112, 111, 110, 108, 103];
        foreach ($students->take(10) as $sIdx => $student) {
            $surahNum = $surahsToSeed[$sIdx % count($surahsToSeed)];
            $passed = $sIdx % 4 !== 3;
            $score = $passed ? (84 + ($sIdx % 14)) : 68;

            $qRecord = MemorizationRecord::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'kind' => MemorizationKind::Quran->value,
                    'surah_from' => $surahNum,
                    'recorded_on' => $today->subDays($sIdx % 5)->toDateString(),
                ],
                [
                    'teacher_id' => $teacher->id,
                    'rubric_version_id' => $rubricVersion->id,
                    'type' => 'ziyadah',
                    'ayah_from' => 1,
                    'surah_to' => $surahNum,
                    'ayah_to' => 4,
                    'scores' => ['Kelancaran' => $score, 'Tajwid' => $score, 'Makhraj' => $score],
                    'final_score' => $score,
                    'predicate' => $score >= 90 ? 'A' : ($score >= 80 ? 'B' : 'C'),
                    'passed' => $passed,
                    'note' => $passed ? 'Lancar dan makhraj baik.' : 'Perlu mengulang panjang pendek bacaan.',
                ],
            );

            if ($passed) {
                for ($ayah = 1; $ayah <= 4; $ayah++) {
                    MemorizedAyah::query()->firstOrCreate(
                        ['student_id' => $student->id, 'surah' => $surahNum, 'ayah' => $ayah],
                        ['first_passed_record_id' => $qRecord->id],
                    );
                }
            }

            // Hadits & Doa record
            MemorizationRecord::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'kind' => MemorizationKind::Hadith->value,
                    'memorization_material_id' => $hadithModels[$sIdx % count($hadithModels)]->id,
                ],
                [
                    'teacher_id' => $teacher->id,
                    'rubric_version_id' => $rubricVersion->id,
                    'scores' => ['Kelancaran' => 88, 'Tajwid' => 85, 'Makhraj' => 86],
                    'final_score' => 86.5,
                    'predicate' => 'B',
                    'passed' => true,
                    'recorded_on' => $today->subDays(2)->toDateString(),
                ],
            );

            MemorizationRecord::query()->firstOrCreate(
                [
                    'student_id' => $student->id,
                    'kind' => MemorizationKind::Prayer->value,
                    'memorization_material_id' => $prayerModels[$sIdx % count($prayerModels)]->id,
                ],
                [
                    'teacher_id' => $teacher->id,
                    'rubric_version_id' => $rubricVersion->id,
                    'scores' => ['Kelancaran' => 92, 'Tajwid' => 90, 'Makhraj' => 90],
                    'final_score' => 91.0,
                    'predicate' => 'A',
                    'passed' => true,
                    'recorded_on' => $today->subDays(1)->toDateString(),
                ],
            );
        }

        // Praktik Ibadah (PIB)
        $chapWudhu = PibChapter::query()->firstOrCreate(['unit_id' => $mi->id, 'name' => 'Bab 1: Thaharah & Wudhu'], ['sort_order' => 1]);
        $subWudhu = PibSubchapter::query()->firstOrCreate(['pib_chapter_id' => $chapWudhu->id, 'name' => 'Gerakan & Niat Wudhu'], ['sort_order' => 1]);
        $mat1 = PibMaterial::query()->firstOrCreate(['pib_subchapter_id' => $subWudhu->id, 'name' => 'Niat Wudhu & Membasuh Muka'], ['weight' => 1.0, 'sort_order' => 1]);
        $mat2 = PibMaterial::query()->firstOrCreate(['pib_subchapter_id' => $subWudhu->id, 'name' => 'Tertib Gerakan & Doa Sesudah Wudhu'], ['weight' => 1.0, 'sort_order' => 2]);

        $chapSholat = PibChapter::query()->firstOrCreate(['unit_id' => $mi->id, 'name' => 'Bab 2: Sholat Fardhu'], ['sort_order' => 2]);
        $subSholat = PibSubchapter::query()->firstOrCreate(['pib_chapter_id' => $chapSholat->id, 'name' => 'Bacaan & Gerakan Sholat'], ['sort_order' => 1]);
        $mat3 = PibMaterial::query()->firstOrCreate(['pib_subchapter_id' => $subSholat->id, 'name' => 'Takbiratul Ihram & Al-Fatihah'], ['weight' => 1.0, 'sort_order' => 1]);

        foreach ($students->take(10) as $sIdx => $student) {
            foreach ([$mat1, $mat2, $mat3] as $mIdx => $mat) {
                $mistakes = ($sIdx + $mIdx) % 3;
                PibScore::query()->firstOrCreate(
                    ['student_id' => $student->id, 'pib_material_id' => $mat->id, 'academic_year_id' => $year->id],
                    [
                        'mistakes' => $mistakes,
                        'score' => max(70, 100 - ($mistakes * 5)),
                        'assessed_by' => $teacher->id,
                    ],
                );
            }
        }
    }

    /**
     * @param  Collection<int, Student>  $students
     */
    private function seedDormitoryAndBoardingPasses(Unit $mi, Collection $students, User $admin): void
    {
        $roomPutra = DormitoryRoom::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Kamar Al-Farabi 01'],
            ['building' => 'Asrama Putra', 'gender' => Gender::Male->value, 'capacity' => 8, 'is_active' => true],
        );
        $roomPutri = DormitoryRoom::query()->firstOrCreate(
            ['unit_id' => $mi->id, 'name' => 'Kamar Khadijah 01'],
            ['building' => 'Asrama Putri', 'gender' => Gender::Female->value, 'capacity' => 8, 'is_active' => true],
        );

        $today = CarbonImmutable::now('Asia/Makassar');
        $boys = $students->where('gender', Gender::Male)->take(4);
        $girls = $students->where('gender', Gender::Female)->take(4);

        foreach ($boys as $student) {
            DormitoryPlacement::query()->firstOrCreate(
                ['dormitory_room_id' => $roomPutra->id, 'student_id' => $student->id, 'left_on' => null],
                ['placed_on' => $today->subMonths(3)->toDateString(), 'placed_by' => $admin->id],
            );
        }
        foreach ($girls as $student) {
            DormitoryPlacement::query()->firstOrCreate(
                ['dormitory_room_id' => $roomPutri->id, 'student_id' => $student->id, 'left_on' => null],
                ['placed_on' => $today->subMonths(3)->toDateString(), 'placed_by' => $admin->id],
            );
        }

        // Boarding passes (Izin Pulang Asrama)
        $boarders = $boys->merge($girls)->values();
        if ($boarders->count() >= 2) {
            BoardingPass::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'student_id' => $boarders[0]->id, 'departure_date' => $today->subDays(1)->toDateString()],
                [
                    'reason' => 'Acara pernikahan keluarga di Pomalaa',
                    'pickup_name' => 'H. Abdul Malik',
                    'pickup_relation' => 'Ayah Kandung',
                    'expected_return_date' => $today->addDays(1)->toDateString(),
                    'status' => 'out',
                    'recorded_by' => $admin->id,
                ],
            );

            BoardingPass::query()->firstOrCreate(
                ['unit_id' => $mi->id, 'student_id' => $boarders[1]->id, 'departure_date' => $today->subDays(7)->toDateString()],
                [
                    'reason' => 'Kontrol kesehatan di puskesmas',
                    'pickup_name' => 'Ibu Siti',
                    'pickup_relation' => 'Ibu Kandung',
                    'expected_return_date' => $today->subDays(6)->toDateString(),
                    'returned_at' => $today->subDays(6)->setTime(17, 30),
                    'status' => 'returned',
                    'recorded_by' => $admin->id,
                ],
            );
        }
    }
}
